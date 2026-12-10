<?php

namespace Tests\Feature\Printing;

use App\Models\User;
use App\Services\Printing\EscPosImageRasterizer;
use App\Services\Printing\MonochromeBitmap;
use App\Services\Printing\MonochromeImage;
use App\Services\Printing\PublicDiskFile;
use App\Services\Printing\TsplImageRasterizer;
use GdImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers the black and white version of the images of a template.
 *
 * A printer with a single ink cannot reproduce a colour, so every colour of an
 * image is printed as a dot: the orange letter of a logo used to be judged by
 * its brightness and came out of the printer as nothing.
 */
class MonochromeImageTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMobileApiContext();
        $this->user = $this->ownerUser();
    }

    /** Address of an image of the business: the ones the server may download. */
    private function ownImageUrl(string $file = 'logo.png'): string
    {
        return rtrim((string) config('app.url'), '/') . '/storage/' . $file;
    }

    #[Test]
    public function it_answers_the_image_with_black_and_white_only(): void
    {
        $url = $this->ownImageUrl();
        Http::fake([$url => Http::response($this->colourLogo(255, 200, 60), 200, ['Content-Type' => 'image/png'])]);

        $response = $this->actingAs($this->user)
            ->get(route(MonochromeImage::ROUTE, ['src' => $url]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $image = imagecreatefromstring((string) $response->getContent());

        $this->assertInstanceOf(GdImage::class, $image);

        // The PNG is a palette of two colours, so it has to be flattened before
        // reading the colour of a pixel instead of its index.
        imagepalettetotruecolor($image);

        // The light orange of the logo is printed as ink, not dropped as white.
        $this->assertSame(0x000000, imagecolorat($image, 30, 20) & 0xFFFFFF);

        // The paper around it is still paper.
        $this->assertSame(0xFFFFFF, imagecolorat($image, 60, 5) & 0xFFFFFF);

        // Two colours, so no client has anything left to decide.
        for ($y = 0; $y < imagesy($image); $y++) {
            for ($x = 0; $x < imagesx($image); $x++) {
                $colour = imagecolorat($image, $x, $y) & 0xFFFFFF;

                $this->assertContains($colour, [0x000000, 0xFFFFFF]);
            }
        }

        imagedestroy($image);
    }

    #[Test]
    public function it_serves_the_image_to_a_print_client_through_the_signed_link(): void
    {
        $url = $this->ownImageUrl();
        Http::fake([$url => Http::response($this->colourLogo(255, 200, 60), 200, ['Content-Type' => 'image/png'])]);

        $link = MonochromeImage::printUrl($url);

        $this->assertIsString($link);
        $this->assertNotSame($url, $link);

        // The plugin has no session: the signature of the link is its proof.
        $this->get($link)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    /**
     * The cache of the application is a table of the database: a raw PNG in a
     * text column of mysql is refused ("Incorrect string value"), so the image
     * is kept encoded and the preview of the ticket stops breaking.
     */
    #[Test]
    public function it_keeps_the_converted_image_in_a_text_cache_store(): void
    {
        config(['cache.default' => 'database']);

        $url = $this->ownImageUrl();
        Http::fake([$url => Http::response($this->colourLogo(255, 200, 60), 200, ['Content-Type' => 'image/png'])]);

        $png = MonochromeImage::png($url);

        $this->assertIsString($png);

        $stored = Cache::get('print:monochrome:' . sha1($url));

        $this->assertIsString($stored);
        $this->assertSame($png, base64_decode($stored, true));

        // ASCII only: a text column of any charset accepts it.
        $this->assertTrue(mb_check_encoding($stored, 'ASCII'));

        // The second read comes from the cache: the image is downloaded once.
        $this->assertSame($png, MonochromeImage::png($url));
        Http::assertSentCount(1);
    }

    /**
     * The merchant may open the POS from another name of the same server —the IP
     * of the local network, the www of the domain— and the template keeps that
     * name. The picture is still one of ours: it is read from the disk of the
     * application instead of being asked for over HTTP, which was the slowest
     * step of printing a logo.
     */
    #[Test]
    public function it_reads_an_image_of_its_own_disk_through_another_host(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('6914/logo.png', $this->colourLogo(255, 200, 60));

        $url = 'http://192.168.1.50:8000/storage/6914/logo.png';

        $this->assertTrue(MonochromeImage::isOwnImage($url));

        Http::fake();

        $png = MonochromeImage::png($url);

        $this->assertIsString($png);

        // No request to itself: the file is already on the disk.
        Http::assertNothingSent();
    }

    /**
     * The address is checked against the disk, never against the private network
     * of the business: `../` would step out of the folder of the application.
     */
    #[Test]
    public function it_never_reads_a_file_outside_the_public_disk(): void
    {
        Storage::fake('public');

        $this->assertNull(PublicDiskFile::relativePath('https://ezyventas.test/storage/../../.env'));
        $this->assertNull(PublicDiskFile::readablePath('https://ezyventas.test/storage/../.env'));

        // A folder of the template gallery that is not on the disk either.
        $this->assertFalse(MonochromeImage::isOwnImage('https://192.168.1.50:8000/storage/99/otra.png'));
    }

    #[Test]
    public function it_leaves_the_image_of_another_site_untouched(): void
    {
        $url = 'https://otro-sitio.test/logo.png';

        $this->assertSame($url, MonochromeImage::printUrl($url));

        // The conversion downloads the file, so reading a foreign address from
        // the server would open the private network of the business (SSRF).
        $response = $this->actingAs($this->user)
            ->get(route(MonochromeImage::ROUTE, ['src' => $url]));

        $response->assertRedirect();
        $response->assertSessionHasErrors('src');
    }

    #[Test]
    public function it_needs_a_session_or_a_signature(): void
    {
        $this->getJson(route(MonochromeImage::ROUTE, ['src' => $this->ownImageUrl()]))
            ->assertForbidden();
    }

    /**
     * The printer does not dither a colour: it only knows ink and paper, so an
     * orange logo must arrive exactly as a black one.
     */
    #[Test]
    public function it_rasterizes_a_colour_image_with_the_ink_of_the_printer(): void
    {
        $colourUrl = $this->ownImageUrl('naranja.png');
        $blackUrl = $this->ownImageUrl('negro.png');

        Http::fake([
            $colourUrl => Http::response($this->colourLogo(255, 200, 60), 200, ['Content-Type' => 'image/png']),
            $blackUrl => Http::response($this->colourLogo(0, 0, 0), 200, ['Content-Type' => 'image/png']),
        ]);

        $escPosColour = EscPosImageRasterizer::command($colourUrl, EscPosImageRasterizer::DOTS_58MM);
        $escPosInk = EscPosImageRasterizer::command($blackUrl, EscPosImageRasterizer::DOTS_58MM);

        $this->assertNotNull($escPosColour);
        $this->assertSame($escPosInk, $escPosColour);

        $tsplColour = TsplImageRasterizer::command($colourUrl, 384, 0, 0);
        $tsplInk = TsplImageRasterizer::command($blackUrl, 384, 0, 0);

        $this->assertNotNull($tsplColour);
        $this->assertSame($tsplInk, $tsplColour);

        // The square is really printed: the dots of ink are there.
        $bitmap = MonochromeBitmap::fromUrl($colourUrl, EscPosImageRasterizer::DOTS_58MM);

        $this->assertNotNull($bitmap);

        $ink = 0;

        foreach (str_split($bitmap['data']) as $byte) {
            $ink += substr_count(decbin(ord($byte)), '1');
        }

        // The logo draws a square of 101 x 21 dots; the paper around it is blank.
        $this->assertGreaterThanOrEqual(2000, $ink);
    }

    /**
     * PNG of a real logo: white paper and a coloured square on top of it.
     */
    private function colourLogo(int $red, int $green, int $blue): string
    {
        $image = imagecreatetruecolor(120, 40);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 10, 10, 110, 30, imagecolorallocate($image, $red, $green, $blue));

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }
}
