<?php

namespace App\Http\Controllers\Printing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Printing\ShowMonochromeImageRequest;
use App\Services\Printing\MonochromeImage;
use Illuminate\Http\Response;

/**
 * Answers the image of a template converted to white paper and black ink.
 *
 * The same PNG is shown by the preview and sent to the printer, so what the
 * merchant sees is what the paper gets.
 */
class MonochromeImageController extends Controller
{
    public function __invoke(ShowMonochromeImageRequest $request): Response
    {
        $png = MonochromeImage::png((string) $request->validated('src'));

        abort_if($png === null, 404, 'No se pudo leer la imagen.');

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
