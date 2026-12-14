# 14 — Reports & Dashboard Module

---

## What It Does
Main dashboard with sales KPIs, financial control/reports, inventory reports, product performance reports, and data export capabilities. Provides analytics across sales, expenses, services, and staff performance.

---

## Key Files

### Backend
| File | Role |
|---|---|
| `app/Http/Controllers/DashboardController.php` | Main dashboard + expiring layaways, upcoming deliveries |
| `app/Http/Controllers/FinancialReportController.php` | Financial control page + export |
| `app/Http/Controllers/TopProductsReportController.php` | Detailed best-sellers report page + Excel export |
| `app/Http/Controllers/InventoryReportController.php` | Inventory reports |
| `app/Http/Controllers/ImportExportController.php` | Multi-entity import/export |
| `app/Services/SalesDashboardService.php` | Sales dashboard data aggregation |
| `app/Services/FinancialReportService.php` | Financial report logic |
| `app/Services/FinancialReports/SalesInsightsService.php` | Trend lines, best sellers, detailed product performance, category participation, top customers and weekday/hour heatmap |
| `app/Services/FinancialReports/FinancialReportScopeService.php` | Shared branch permission scoping and date-range resolution |
| `app/Services/InventoryReportService.php` | Inventory analytics |
| `app/Services/CustomerReportService.php` | Customer analytics |
| `app/Services/ExpenseReportService.php` | Expense analytics |
| `app/Services/ServiceOrderReportService.php` | Service order analytics |
| `app/Services/QuoteInvoiceReportService.php` | Quote/invoice analytics |
| `app/Services/PromotionReportService.php` | Promotion performance |
| `app/Services/CashRegisterReportService.php` | Cash register reports |
| `app/Services/StaffPerformanceService.php` | Staff performance metrics |
| `app/Exports/FinancialReportExport.php` | Multi-sheet financial Excel export |
| `app/Exports/TopProductsExport.php` | Best-sellers ranking Excel export |
| `app/Exports/Sheets/` | Individual sheets for financial export |
| `routes/web/reports.php` | Financial export route |
| `routes/web/products-reports.php` | Legacy redirects into `financial-control.inventory` |
| `routes/web/import-export.php` | Import/export routes |
| `routes/web/financial-control.php` | Financial control and best-sellers report routes |

### Frontend
| File | Purpose |
|---|---|
| `Pages/Dashboard.vue` | Main dashboard |
| `Pages/FinancialControl/Index.vue` | Financial reports dashboard (KPI cards, trends, rankings and heatmap) |
| `Pages/FinancialControl/TopProducts.vue` | Detailed best-sellers report (4 KPIs, sortable ranking and product links) |
| `Pages/FinancialControl/Inventory.vue` | Inventory tab of the financial reports module: report selector plus the inventory overview cards (valuation and slow-moving merchandise) |
| `Pages/FinancialControl/Inventory/PrintReport.vue` | Printed inventory report |
| `Pages/FinancialControl/Partials/` | Report filters, shared Ventas/Inventario tabs, metric cards, product ranking, recent customers, breakdown cards, heatmap, bank accounts and detail modals |
| `Pages/Admin/Reports/Index.vue` | Super-admin reports |
| `Components/DashboardGraph.vue` | Chart.js graph component |

---

## Main Endpoints

### Dashboard
- `GET /dashboard` — Main dashboard view
- `GET /dashboard/expiring-layaways` — Expiring layaway alerts
- `GET /dashboard/upcoming-deliveries` — Upcoming delivery orders

### Financial Control
- `GET /financial-control` — `financial-control.index` — Financial report dashboard. Accepts `start_date`, `end_date`, `range` (`day`, `week`, `month`, `year`, `custom`) and `branch_id` (owners can switch branches; team members stay on their own).
- `GET /financial-control/export` — `financial-control.export` — Excel export for the selected dates and branch.
- `GET /financial-control/top-products` — `financial-control.top-products` — Detailed best-sellers report. Accepts the same date/branch filters plus `sort` (`sales`, `quantity`, `profit`).
- `GET /financial-control/top-products/export` — `financial-control.top-products.export` — Excel export of the detailed product ranking.
- `GET /financial-control/inventory` — `financial-control.inventory` — Inventory tab of the financial reports module. Accepts `report_type`, `start_date`, `end_date`, `category_id`, `order_by`, `group_by`, `min_stock` and `limit`.
- `GET /financial-control/inventory/print` — `financial-control.inventory.print` — Printable inventory report.

### Legacy product/inventory report URLs
- `GET /productos/reportes` — `products.reports` — 301 redirect to `financial-control.inventory` (keeps old bookmarks working)
- `GET /productos/reportes/imprimir` — `products.reports.print` — 301 redirect to `financial-control.inventory.print`

### Import/Export
- `GET /export/products` — Export products to Excel
- `GET /export/products/info` — Product export metadata
- `POST /import/products` — Import products from Excel
- `GET /export/customers` — Export customers
- `POST /import/customers` — Import customers
- `GET /export/expenses` — Export expenses
- `POST /import/expenses` — Import expenses
- `GET /export/services` — Export services
- `POST /import/services` — Import services
- `GET /export/service-orders` — Export service orders
- `POST /import/service-orders` — Import service orders
- `GET /export/quotes` — Export quotes

---

## Dashboard KPIs

The dashboard is intentionally a snapshot, not a report. It keeps:
- Today's sales total (with the change versus yesterday)
- Expiring layaways, upcoming deliveries and the total customers owe (each opens its detail dialog)
- Weekly sales trend and the operations status (cash registers and service orders)
- Header links into the two report tabs (both gated by `financial_reports.access`): `financial-control.index` for Ventas and `financial-control.inventory` for Inventario

Everything that used to be a dashboard insight card now lives inside the reports, so there is a single source of truth per metric:
- **Financial report** (`FinancialControl/Index.vue`): treasury, secondary metrics, top products, sales by category, top customers, recent customers (`recentCustomers`, customer names only), payment methods, heatmap, expenses by category, sales by channel and bank accounts.
- **Inventory report** (`FinancialControl/Inventory.vue`, Inventario tab): overview block with the current inventory valuation and the slow-moving merchandise (capital tied, period label and "Ver detalle" drill-downs that load the matching report inline through an Inertia partial reload). The products module no longer hosts a reports dialog: its "Reportes de inventario" action navigates to this tab.

---

## Dependencies
- **All modules**: Reports pull data from transactions, products, customers, expenses, etc.
- **Maatwebsite Excel**: All exports use this package
- **Chart.js**: Dashboard graphs

---

## Known Limitations / Technical Debt
1. **No date range picker on dashboard** — Dashboard shows today/current period without custom date selection.
2. **Reports use direct DB queries** — Some report services may bypass Eloquent for performance, making them harder to maintain.
3. **Import is fragile** — Excel imports have no error recovery; if one row fails, the whole import may fail.
4. **No scheduled reports** — No automated email delivery of reports.
5. **No comparison periods** — Reports show absolute numbers without YoY or period-over-period comparison.
6. **Mobile dashboard is separate** — `IndexMobile.vue` in POS may have different features than desktop.
