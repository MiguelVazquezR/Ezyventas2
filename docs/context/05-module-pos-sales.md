# 05 — POS & Sales (Transactions) Module

---

## What It Does
Point of Sale terminal (desktop and mobile views), transaction processing (sales, layaways, credit sales, delivery orders), payment registration, product exchanges, and layaway management. This is the core revenue-generating module.

---

## Key Files

### Backend
| File | Role |
|---|---|
| `app/Models/Transaction.php` | Central sales entity with computed totals |
| `app/Models/TransactionItem.php` | Line items (polymorphic to products/services) |
| `app/Models/Payment.php` | Payment records per transaction |
| `app/Enums/TransactionStatus.php` | `completado`, `pendiente`, `cancelado`, `reembolsado`, `apartado`, `cambiado`, `por_entregar`, `en_ruta`, `entregado_por_pagar` |
| `app/Enums/TransactionChannel.php` | Sales channel (POS, online, etc.) |
| `app/Enums/PaymentMethod.php` | `efectivo`, `tarjeta`, `transferencia` |
| `app/Enums/PaymentStatus.php` | Payment statuses |
| `app/Actions/Transactions/ProcessLayawayExchange.php` | Layaway-to-sale exchange |
| `app/Actions/Transactions/ProcessProductExchange.php` | Product exchange logic |
| `app/Actions/Store/CreateStoreTransactionAction.php` | Online store → transaction creation |
| `app/Http/Controllers/PointOfSaleController.php` | POS terminal + checkout |
| `app/Http/Controllers/TransactionController.php` | Transaction CRUD + operations |
| `app/Http/Controllers/PaymentController.php` | Payment registration |
| `app/Http/Controllers/TransactionPaymentController.php` | Payment CRUD on transactions |
| `app/Services/PaymentService.php` | Payment business logic |
| `app/Services/TransactionPaymentService.php` | Payment processing |
| `app/Services/TransactionQueryService.php` | Transaction search/filter queries |
| `routes/web/POS.php` | POS routes |
| `routes/web/transactions.php` | Transaction routes |
| `routes/web/payments.php` | Payment routes |

### Frontend
| File | Purpose |
|---|---|
| `Pages/POS/Index.vue` | Desktop POS terminal |
| `Pages/POS/IndexMobile.vue` | Mobile POS terminal |
| `Pages/POS/Partials/PosLeftPanel.vue` | Product grid + toolbar shared by both terminals |
| `Pages/POS/Partials/ProductCard.vue` | Grid card of the catalogue |
| `Pages/POS/Partials/ProductListRow.vue` | List row of the catalogue (same actions as the card) |
| `Pages/POS/Partials/ShoppingCart.vue` | Cart, customer picker and totals |
| `Pages/POS/Partials/CartDiscountModal.vue` | Order level discount (amount or percentage) |
| `Pages/POS/Partials/OrderFormModal.vue` | Three-step delivery order wizard (pedido) |
| `Pages/POS/Partials/OrderWizard/` | Wizard steps: fulfillment, customer and logistics |
| `Pages/POS/Partials/OrderCreatedModal.vue` | Success modal of a contra entrega order (confetti, folio and total) |
| `Composables/orderAddress.js` | Address shape helpers shared by the wizard and its tests |
| `Composables/useConfetti.js` | In-house canvas confetti burst (no dependency) |
| `Pages/Transaction/Index.vue` | Transaction list/history |
| `Pages/Transaction/Show.vue` | Transaction detail |
| `Components/VirtualNumpad.vue` | On-screen number pad |
| `Components/PaymentModal.vue` | Payment collection modal |
| `Components/PaymentModalPartials/` | Payment sub-components |
| `Components/CreateProductModal.vue` | Quick product creation from POS |
| `Components/CreateCustomerModal.vue` | Quick customer creation from POS |

### POS keyboard shortcuts (desktop terminal)

Declared once in `Composables/posShortcuts.js`, bound by `Composables/usePosShortcuts.js` and
rendered by `Pages/POS/Partials/KeyboardShortcutsModal.vue` (the "Atajos de teclado" button).

| Key | Action |
|---|---|
| F12 | Collect the current sale (opens the payment modal) |
| F2 | Focus the product search / barcode box |
| F3 | Focus the customer selector |
| F4 | Open the pending carts popover |
| F8 | Hold the current sale |
| F10 | Clear the cart (asks for confirmation) |
| Esc | Close the open dialog/overlay (also closes the virtual numpad) |
| Alt + L | Open the online-store orders |
| Alt + P | Quick product creation |
| Alt + C | Session summary popup |
| Alt + S | Switch between retail and comandas |
| Alt + T | Toggle the on-screen keyboard |
| Alt + K | Open "Productos a granel" |
| Alt + V | Switch the catalogue between grid and list |
| Alt + X | Close the cash session (corte de turno) |
| F11 | Native browser fullscreen — never intercepted |

Shortcuts stay inert while a modal is open. The Alt combos live in a separate, case-insensitive map
inside `resolvePosShortcut`, so plain letters keep reaching the barcode buffer of `PosLeftPanel`;
Ctrl and Meta (and AltGr, which arrives as Ctrl + Alt) are never intercepted. Firefox reserves some
Alt + letter combinations for its own menu and `preventDefault` does not stop them, so Chrome and Edge
are the supported terminals. `shortcutDisplay(action)` prints the label of a key ("Alt + V"), which is
how tooltips and the "Más opciones" rows reuse this same table instead of hard-coding keys.

Opening the POS only collapses the sidebar (`usePosFocusMode({ autoFullscreen: false })`): browser
fullscreen is manual (toolbar button or F11), so the terminal never takes over the screen on entry.

### Catalogue view (grid / list)

The product panel has two layouts. The choice lives in `PosLeftPanel.vue`, is persisted in
`localStorage` (`pos.productView`, default `grid`) and is switched with the "Más opciones" row or
Alt + V.

- **Grid**: `ProductCard.vue` (unchanged behaviour).
- **List**: `ProductListRow.vue`, one row per product. Clicking the row adds the product to the cart;
  when the product has variants it opens `ProductDetailModal` instead, exactly like the card's primary
  action. The thumbnail opens the detail sheet on click.

Both layouts paint the picture the payload carries. A product without photos gets
`public/images/empty_image.png`: the fallback is resolved on the server
(`ProductCatalogService::payload()`), so the grid, the list, the detail sheet, the cart, the review
panel and the mobile API show the same bundled image instead of an external placeholder service.
`Support/catalog/productImage.js` (`DEFAULT_PRODUCT_IMAGE`, `productImageUrl()`) holds the same path
for the views that build a product on the fly, such as the quick-create of the POS.

### Order level discount (cart)

`ShoppingCart.vue` keeps `discount = { mode: 'amount' | 'percent', value }` and resolves it against
the live subtotal, so `manualDiscount` is money, is capped at the subtotal and follows the cart when a
line is added or removed. `CartDiscountModal.vue` edits it (amount or percentage, with a preview and a
validation message). The value feeds `totalDiscount`/`total`, travels to the checkout endpoint as
`total_discount` (the server recalculates `subtotal - total_discount`) and is forwarded to
`OrderFormModal` through the `open-order-modal` payload so a delivery order charges the same total.
Clearing the cart resets the discount.

The totals area prints each discount exactly once, as a bounded concept: the cart discount created with
the modal (click it to edit, the x removes it), `itemsDiscount` when a line sits below its list price,
and one row per automatic cart promotion. The plain "Descuento / Agregar" row only appears while the
cart has no manual discount.

### Delivery order wizard (pedido)

"Crear un nuevo pedido" (`OrderFormModal.vue`) is a PrimeVue `Stepper` with three panels, so the
cashier never jumps back and forth: the footer only advances when the current step is valid.

1. **Entrega** (`OrderWizard/FulfillmentStep.vue`) — `delivery` or `pickup`.
2. **Cliente** (`OrderWizard/CustomerStep.vue`) — customer search against `pos.customers.search`,
   quick creation with `CreateCustomerModal`, and the contact name/phone of who receives.
3. **Logística** (`OrderWizard/DeliveryStep.vue`) — date and time plus the address accordion; the step
   renders the pickup notice instead of the address when the order is collected in the store.

The step 3 address sits inside a PrimeVue `Accordion` collapsed to a single row (map icon, "Dirección"
and a summary): it opens by itself when the selected customer has no address, so the cashier types it,
and stays closed when the address was already prefilled. The state field is a filterable `Select` fed by
`constants/mexicanStates.js` (the 32 states, frozen); a value stored in another format stays selectable
instead of being dropped. At the end of the form a `ToggleSwitch` ("Guardar dirección al cliente")
decides whether the address is written back to the customer profile, and it is on by default.

The step also closes with the order breakdown (productos, envío and the total in `text-3xl font-light`);
the dialog footer keeps only the right-aligned total, so the amount is confirmed in every step.

`Composables/orderAddress.js` owns the address shape (`street`, `exterior_number`, `interior_number`,
`neighborhood`, `city`, `state`, `zip_code`, `notes`), normalises the JSON stored in `customers.address`
(and the legacy `{ text }` / plain string), composes the single `shipping_address` line the order stores
capped at 255 characters, builds the structured `customer_address` payload written back to the profile
(`toCustomerAddress`, which never sends keys the form does not edit), and decides when the address is
complete (street, colonia and city).

Selecting a customer prefills the contact and the delivery address; a customer without an address
leaves the form empty so nothing typed before is reused by mistake. Shipping cost uses the virtual
numpad and is forced to `0` on pickup. The submit payload is
`{ contact_name, contact_phone, fulfillment, delivery_date, shipping_address, shipping_cost, notes,
customer_address, save_customer_address }`, which the page maps into `contact_info` (`name`, `phone`,
`type`, `fulfillment`) plus the order fields of `pos.store-order`. `CreateStoreOrderRequest` validates
`contact_info.fulfillment` as `delivery|pickup` and the address block per field.

On the backend `CreateStoreOrderAction` strips `customer_address` / `save_customer_address` before
delegating to `TransactionPaymentService` (the payment service only sees order data) and, when the flag
is on and there is a customer, hands the address to `Services/Customers/CustomerAddressService::save()`.
The service merges only the eight editable fields, preserves the rest of the stored record (for example
`cross_streets`) and drops the legacy `text` key. `PointOfSaleController::getCustomersData()` and
`searchCustomers()` select `address` so the wizard can prefill it; after a successful order the page
refreshes the local customer copy (`syncCustomerAddress`) before `clearCart()` discards the selection.

### Order completion (contra entrega / pago inmediato)

`TransactionController::storeOrder()` answers with one of two flashes, so each way of finishing an
order keeps its own feedback:

- **Contra entrega** (the request carries no `payments`): the response flashes `order_created`
  (`{ id, folio, total }`). The POS opens `Partials/OrderCreatedModal.vue` —confetti, animated check,
  folio, total and the note on how to update the status— instead of a toast or the ticket preview.
  "Ver pedidos" closes it and opens the orders modal of `PosLeftPanel` (`openOrders()`); "Nueva venta"
  only closes it. The `Alt + L` label comes from `shortcutDisplay('orders')`, so the key printed in the
  dialog can never drift from the real shortcut.
- **Pago inmediato** (the request carries payments): unchanged. The flash keeps `success` plus
  `print_data`, the global toast of `AppLayout` fires and `PrintModal` previews the ticket.

Both terminals null `flash.order_created` / `flash.success` as soon as they consume it, because the
partial reload that follows the order would otherwise fire the global toast listener again.
`Composables/useConfetti.js` is the in-house canvas burst (no dependency): one pop around the check
plus a short rain of side bursts, painted above the dialogs, inert to the pointer and skipped when the
system asks for reduced motion.

### POS toolbar (desktop and mobile)

`Pages/POS/Partials/PosLeftPanel.vue` renders seven controls, left to right: online-store orders
(only when the business has a store), quick product creation, session summary, pending carts (with a
count badge), fullscreen (desktop only), **"Más opciones"** and "Cerrar caja".

- The session summary popup shows the cash balance, the card/transfer totals of the session, a
  **"Movimiento de caja"** row and a **"Ver resumen"** row that opens `SessionHistoryModal`.
- **"Movimiento de caja"** is the only manual cash entry point: it opens `CashMovementModal`, where
  the cashier picks **ingreso** or **retiro** with a toggle instead of choosing between two buttons.
  The dialog posts to `session-cash-movements.store` with the selected `type` (`ingreso|egreso`).
- **"Más opciones"** (`pi pi-ellipsis-v`) groups the actions a cashier changes once per shift, so the
  bar never grows: switch between retail and comandas, switch the catalogue between grid and list,
  turn the on-screen keyboard on/off, open "Productos a granel" and open "Atajos de teclado".
  Every item is always rendered; there is no "Preferencias de caja"
  button anymore. Each row prints the key that runs it, taken from `posShortcuts.js`.
- The buttons of the bar carry the same keys in their tooltips ("Resumen de sesión (Alt + C)"), so the
  cashier discovers the shortcut without opening the help modal.

The scale is always reachable from the toolbar. The business-level flag
(`scale_enabled` in `smartpos_settings`) still gates the API, so a business with the scale off gets a
403 on those endpoints.

Voice dictation of products has **no business preference**: unlike the scale there is no
`voice_enabled` flag, no switch anywhere in the UI and no 403. The microphone button of the search bar
(and the `Alt + M` shortcut) is always live for any user with `pos.access`; the browser is the only
thing that can stop it, showing the "este navegador no permite dictar por voz" message when the Web
Speech API is missing.

A dictation is a **session**, not a single utterance: `useSpeechRecognition` reports the end of every
utterance through `onEnd`, and `usePosVoice` reopens the microphone (after `RESTART_DELAY`, never after
a fatal error such as `not-allowed`) so the cashier keeps talking without touching the screen. Each
utterance is parsed and sent to `POST /pos/voice/resolve` on its own, and its answer is **prepended** to
the list with `appendVoiceRows`, so the newest lines always sit on top and a long list never hides
whether the microphone was heard (the panel scrolls the list back to the top on every new batch, keyed on
a signature of the first row so a picked or dismissed row keeps the scroll position). A confident line
(`auto`) lands ready to add with no click, a repeated product is merged into its row (the amounts of both
dictations are added) and that merged row jumps to the top as well, and
an ambiguous or missing line stays visible waiting for a decision. The panel has a single **final button**
that sends every ready line to the cart in one pass;
the session only ends when nothing is left to decide (or the cashier closes the panel). Pausing the
microphone keeps the list, so "Reanudar dictado" continues where the cashier left.

The dictation names the **product only**: the cashier sets how much to sell in the list, so the search is
never polluted by an amount or a measure. `parseVoiceCommand` returns `{ consulta, texto }` and drops any
number said in front of the product ("dos cocas", "medio kilo de jitomate") as noise: it leaves the query
—otherwise the matcher would score "dos" against the name— but its value is discarded, and
`POST /pos/voice/resolve` carries no `cantidad` nor `unidad`. `buildVoiceReviewRows` therefore starts
every row at one, and `setVoiceRowQuantity` is the single way the amount changes: the head of each row
renders a PrimeVue `InputNumber` with a stepper (no label, the number is the label) that emits `quantity`
to `usePosVoice.setQuantity`. The floor and the step are the ones the cart applies — `rowQuantityFloor`
returns `1` for the catalog and `0.001` for a product sold in bulk (`is_bulk`), so a product sold by
weight takes fractions (0.25 kg) and the rest whole pieces; a row already added or dismissed ignores the
change, since the cart would never see it.

A product sold in combinations (`requires_variant`) is resolved **inside its own row**:
`VoiceReviewPanel.vue` lists every entry of `product.variant_combinations` with its own photo (the one
of the combination, falling back to the product image) and price, instead of opening the product
sheet. Picking one calls `usePosVoice.chooseVariant(row, variant)`, which keeps the row in the list as
`resolved` carrying `chosenVariant`; `voiceRowPayload` then emits the same `{ product, variant,
quantity }` the product sheet sends to the cart, so the single confirm adds the combination. A row
without its variant is never addable and never merges with another combination of the same product
(`mergeKeyOf` keys on product + variant).

---

## Main Endpoints

### POS (`/pos`)
- `GET /pos` — `pos.index` — POS terminal view
- `POST /pos/checkout` — `pos.checkout` — Process sale
- `POST /pos/layaway` — `pos.layaway` — Create layaway
- `GET /pos/customers/search` — Search customers
- `GET /pos/check-entity` — Check if product/service/customer exists
- `GET /pos/online-orders` — Fetch pending online orders for processing
- `PUT /pos/online-orders/{order}/status` — Update online order status
- `POST /pos/voice/resolve` — `pos.voice.resolve` — Match the lines of a voice dictation against the
  catalogue (gated only by `pos.access`)

### Transactions (`/transactions`)
- `GET /transactions` — `transactions.index` — List/filter transactions
- `GET /transactions/{transaction}` — `transactions.show` — Detail view
- `POST /transactions/{transaction}/cancel` — Cancel transaction
- `POST /transactions/{transaction}/refund` — Full refund
- `POST /transactions/{transaction}/payment` — Add payment
- `PUT /transactions/{transaction}/payments/{payment}` — Edit payment
- `DELETE /transactions/{transaction}/payments/{payment}` — Delete payment
- `POST /transactions/{transaction}/exchange` — Product exchange
- `PUT /transactions/{transaction}/reschedule-order` — Reschedule delivery
- `PUT /transactions/{transaction}/extend-layaway` — Extend layaway expiration
- `POST /transactions/{transaction}/exchange-layaway` — Convert layaway to sale
- `PUT /transactions/{transaction}/update-date` — Change transaction date
- `POST /pos/store-order` — Process online store order as POS transaction

### Payments (`/transactions/{transaction}/payments`)
- `POST /transactions/{transaction}/payments` — `payments.store` — Register payment

---

## Transaction Status Flow

```mermaid
stateDiagram-v2
    [*] --> Pending: Credit sale created
    [*] --> Completed: Cash sale / fully paid
    [*] --> OnLayaway: Layaway created
    Pending --> Completed: Payment received
    OnLayaway --> Completed: Full payment (exchange-layaway)
    OnLayaway --> Cancelled: Expired or cancelled
    Pending --> Cancelled: Cancelled
    Completed --> Refunded: Refund processed
    Completed --> Changed: Product exchanged
    [*] --> ToDeliver: Delivery order
    ToDeliver --> InTransit: Dispatched
    InTransit --> DeliveredUnpaid: Delivered (credit)
    InTransit --> Completed: Delivered + paid
```

---

## Transaction Computed Properties

On `Transaction` model (accessors):
- `total` = `(subtotal - total_discount) + total_tax + shipping_cost`
- `total_paid` = sum of all `payments.amount`
- `remaining_due` = `max(0, total - total_paid)`
- `isFullyPaid()` = `remaining_due <= 0.01` (helper method)

---

## Key Business Rules

1. **Layaway expiration**: Each layaway has `layaway_expiration_date`. After expiry, it can be cancelled.
2. **Credit sales**: Transactions with `status = pendiente` track customer balance via `CustomerBalanceMovement`.
3. **Product exchange**: `ProcessProductExchange` creates a new transaction and marks the original as `cambiado`. Stock is adjusted accordingly.
4. **Layaway exchange**: `ProcessLayawayExchange` converts a layaway to a completed sale, handling partial payments.
5. **Delivery workflow**: Online orders go through `por_entregar → en_ruta → entregado_por_pagar/completado`.

---

## Dependencies
- **Products/Inventory**: Stock deduction during checkout via `processStockChange()`
- **Customers**: Customer balance tracking on credit sales
- **Cash Register**: All POS transactions are linked to a `CashRegisterSession`
- **Payments**: Payment registration tracks cash/bank
- **Promotions**: Cart-level promotions applied via `promotion_transaction` pivot
- **Online Store**: Orders from the store become transactions
- **Invoices**: Transactions can be invoiced (`invoiced` flag)

---

## Known Limitations / Technical Debt
1. **No cart persistence** — If the browser is refreshed during POS, the cart is lost. There's no server-side cart storage.
2. **No receipt auto-print** — Printing is triggered manually via the print modal.
3. **No barcode scanner integration** — Product lookup is by search/name only.
4. **Payment methods are limited** — No card terminal integration (MercadoPago is only for online store and subscriptions).
5. **No tax engine** — `total_tax` is stored as a flat value per transaction, not calculated from a tax rule system.
6. **Layaway management is basic** — No automated expiration job; cancellations must be manual.

---

## Gift cards (tarjetas de regalo)

A gift card is sold from the POS toolbar (`pi pi-gift`, permission `pos.sell_gift_cards`)
and spent later as a discount of a sale (permission `pos.redeem_gift_cards`). The
button is the **first** one of the toolbar and wears the brand color (orange) so the
cashier spots it among the gray secondary buttons.

### Selling

- `SellGiftCardAction` creates **its own sale**: own folio `V-###`, its own cash
  register session, cash-only payment (validated by `StoreGiftCardRequest`), and a
  free-concept line (`transactions_items.itemable_type/id = null`) so no stock is
  touched. The sale shows up in the sales history like any other.
- `GiftCardService::issue` creates the card: folio `TR-###` per branch, 16-symbol
  code (`XXXX-XXXX-XXXX-XXXX`), balance equal to the amount, optional expiry
  (6 / 12 months or none), recipient/sender/message.
- Amount limits: 1 to 10,000 MXN. An open cash session of the branch is required.
- `GiftCardSaleModal.vue` previews the card at the top of the dialog with
  `Components/GiftCards/GiftCardPreview.vue` (credit-card artwork with the business
  logo, or the Ezyventas logo while there is none). The identity comes from the
  `business` prop (`SubscriptionBrandingService`: billing logo first, subscription
  logo after).
- Optional fields (recipient, sender, message) stay folded behind `DisclosurePills`
  chips; only the amount and the expiry are always visible.
- The recipient WhatsApp is digits only, capped at 10 (`sanitizePhone`), and
  `StoreGiftCardRequest` cleans it in `prepareForValidation()` then requires
  `digits:10`.
- The controller flashes `gift_card` (payload with `code`, `public_url` and
  `whatsapp_url`) and the POS opens `GiftCardCreatedModal` to share it; the dialog
  fires the same `useConfetti()` celebration as `OrderCreatedModal`.

### Redeeming

- The cart (`ShoppingCart.vue`) validates the code through
  `POST /pos/gift-cards/validate`, keeps it as its own discount concept and sends
  `gift_card_code` on checkout. The card is capped by what the sale still owes.
- `TransactionPaymentService::handleNewSale` → `applyGiftCard()` redeems the card
  **before** customer balance and direct payments, adds the amount to
  `transactions.total_discount` and records a `gift_card_redemptions` row. Partially
  used cards keep the remainder; exhausted cards become `agotada`.
- Cards belong to the **subscription**, so any branch of the business can redeem them.

### Cancelling

`TransactionCancellationService` voids the card when the sale that issued it is
cancelled, and restores the balance (deleting the redemption) when a sale that spent
a card is cancelled.

### Public page

`GET /gift-cards/{code}` (no auth, `throttle:60,1`) renders `GiftCards/Public/Show.vue`
with `Layouts/GiftCardPublicLayout.vue`: `Components/GiftCards/GiftCardReveal.vue`
opens the envelope (`GiftCardEnvelope.vue`) and the card slides out of it, painted with
the design of the business (`GiftCardPreview.vue` fed by `giftCard.design`, which
`GiftCardService::publicPayload` reads from the gift card template through
`GiftCardDesignService`). The sequence lives in CSS (`is-playing`), lasts ~2 s and is
`prefers-reduced-motion` aware; once the card is out,
`useGiftCardConfetti()` throws confetti and streamers around it. The final frame is the
only thing on the page: the card big in the center with the fallen envelope behind it.
Expired cards are marked `vencida` on visit.

Once the sequence ends, the card turns over: `GiftCardFlip.vue` holds both faces in one
3D object (`perspective`, `transform-style: preserve-3d`, `backface-visibility: hidden`,
`rotateY(180deg)`, 820 ms `cubic-bezier(0.4, 0, 0.2, 1)`, hover lift, glint sweeps and a
click lock while it turns) and `GiftCardBack.vue` paints the reverse in white, pearl gray
and silver with dark navy text, in three sections: header (business name and folio),
codes (the alphanumeric code as the largest text, above one scannable mark) and footer
(expiry over the terms). The mark is a QR inside a square with soft corners framed in
pearl, and the customer swaps it for a CODE128 barcode by tapping the mark itself or the
round swap button next to it — a 250 ms fade and scale, in both directions, on touch
screens too. Both marks encode the very same value: the `code` of the card, the one the
register types and validates, so scanning either one finds the card at the counter. The
hint under the card follows the interaction (*toca el sobre…* → *toca la tarjeta para ver
detalles* → *toca la tarjeta para volver*). Both faces stay rendered, so nothing flickers,
and `prefers-reduced-motion` swaps the faces and the marks with no motion. The QR and
CODE128 barcode of `GiftCardArtwork.vue` are no longer shown anywhere on this page.

### Files

- Backend: `app/Models/GiftCard.php`, `app/Models/GiftCardRedemption.php`,
  `app/Enums/GiftCardStatus.php`, `app/Services/GiftCards/GiftCardService.php`,
  `app/Services/Subscriptions/SubscriptionBrandingService.php`,
  `app/Actions/GiftCards/SellGiftCardAction.php`, `app/Http/Controllers/Pos/GiftCardController.php`,
  `app/Http/Controllers/GiftCards/PublicGiftCardController.php`,
  `app/Http/Requests/GiftCards/*`, `routes/web/gift-cards.php`.
- Frontend: `Pages/POS/Partials/GiftCardSaleModal.vue`, `GiftCardCreatedModal.vue`,
  `Components/GiftCards/GiftCardRedeemModal.vue`, `GiftCardArtwork.vue`,
  `GiftCardPreview.vue`, `GiftCardBack.vue`, `GiftCardFlip.vue`, `GiftCardEnvelope.vue`,
  `GiftCardReveal.vue`, `GiftCardOrnamentLayer.vue`, `GiftCardPatternLayer.vue`,
  `Composables/useGiftCardConfetti.js`, `Pages/GiftCards/Public/Show.vue`.
- Not yet built: physical printing of the cards (a later session).
