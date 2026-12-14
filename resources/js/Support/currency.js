/**
 * Money formatter shared by every dashboard card. Using one instance keeps the
 * same currency, grouping and decimals across KPIs, charts and lists, so two
 * amounts that sit side by side never read differently.
 */
const mxnFormatter = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

export const formatCurrency = (value) => mxnFormatter.format(Number(value) || 0);
