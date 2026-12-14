<?php
/**
 * XDS Zimbabwe — Paynow Return & Live Payment Receipt Page (`/payment/return/`)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/inc/config/index.php';
require_once dirname(__DIR__, 2) . '/inc/seo/index.php';

$system   = xds_get_system();
$orderRef = trim((string)($_GET['ref'] ?? ''));
$token    = trim((string)($_GET['token'] ?? ''));
$user     = xds_current_user();

$activeNav = '';
$pageMeta  = [
    'title'          => 'Payment Status | XDS Zimbabwe',
    'description'    => 'Verify your XDS Zimbabwe Paynow payment confirmation and download or print your service order receipt.',
    'canonical_path' => 'payment/return/',
    'robots'         => 'noindex, nofollow',
    'schemas'        => [xds_seo_organization_schema($system)],
];

require dirname(__DIR__, 2) . '/inc/layout/header.php';
?>

<section class="page-banner" aria-label="Payment Status">
  <img src="<?= e(xds_image_asset('banner-credit.webp')) ?>" alt="XDS Zimbabwe Online Payment Confirmation" class="page-banner-img">
  <div class="page-banner-overlay" aria-hidden="true"></div>
  <div class="container page-banner-content">
    <nav class="breadcrumb" aria-label="Breadcrumb">
      <a href="<?= e(xds_url('')) ?>">Home</a>
      <span>/</span>
      <span aria-current="page">Payment Confirmation</span>
    </nav>
    <h1>Payment Confirmation</h1>
    <p class="page-banner-lead">Live Paynow Zimbabwe transaction verification and service order receipt.</p>
  </div>
</section>

<section class="section">
  <div class="container" style="max-width:780px;">
    <?php if ($orderRef === ''): ?>
      <div class="glass-card" style="padding:36px;text-align:center;">
        <div class="service-icon-orb" style="width:62px;height:62px;margin:0 auto 16px;">
          <i data-lucide="alert-circle" style="width:30px;height:30px;"></i>
        </div>
        <h2>Missing Order Reference</h2>
        <p style="margin-bottom:24px;">We could not identify a payment reference from this link. If you recently completed a payment, check your email or contact our Harare desk.</p>
        <div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap;">
          <a href="<?= e(xds_url('products/credit-information/')) ?>" class="btn btn-primary">Credit Information Services</a>
          <a href="<?= e(xds_url('contact/')) ?>" class="btn btn-glass">Contact Support</a>
        </div>
      </div>
    <?php else: ?>
      <div
        id="xds-payment-return-root"
        class="glass-card paynow-return-card"
        data-order-ref="<?= e($orderRef) ?>"
        data-receipt-token="<?= e($token) ?>"
        data-status-url="<?= e(xds_url('inc/paynow/status.php?ref=' . rawurlencode($orderRef) . ($token !== '' ? '&token=' . rawurlencode($token) : ''))) ?>"
        data-back-credit="<?= e(xds_url('products/credit-information/')) ?>"
        data-back-portal="<?= e(xds_url('credit-portal/')) ?>"
        data-is-logged-in="<?= $user !== null ? '1' : '0' ?>"
      >
        <div class="paynow-return-head" id="pr-status-banner">
          <div class="paynow-status-orb is-pending" id="pr-status-orb">
            <i data-lucide="loader-2" class="paynow-spin"></i>
          </div>
          <div>
            <span class="category-badge" id="pr-status-pill">Verifying Payment</span>
            <h2 id="pr-status-title" style="margin:8px 0 4px;">Confirming With Paynow Zimbabwe...</h2>
            <p id="pr-status-desc" style="margin:0;font-size:0.94rem;">
              Order Reference: <strong><?= e($orderRef) ?></strong>. Please keep this page open while we confirm settlement.
            </p>
          </div>
        </div>

        <div id="pr-express-box" class="paynow-express-panel" style="display:none;"></div>

        <div id="pr-receipt-body" style="display:none;margin-top:24px;">
          <div class="paynow-meta-grid" id="pr-meta-grid"></div>
          <div class="paynow-items-box" id="pr-items-box"></div>
        </div>

        <div class="paynow-return-actions" id="pr-actions">
          <button type="button" class="btn btn-glass btn-sm" id="pr-recheck-btn">
            <i data-lucide="refresh-cw"></i>
            <span>Re-check Status</span>
          </button>
          <button type="button" class="btn btn-primary btn-sm" id="pr-print-btn" style="display:none;" onclick="window.print()">
            <i data-lucide="printer"></i>
            <span>Print Receipt</span>
          </button>
          <a href="<?= e($user !== null ? xds_url('credit-portal/') : xds_url('products/credit-information/')) ?>" class="btn btn-lime btn-sm">
            <i data-lucide="arrow-left"></i>
            <span><?= $user !== null ? 'Back to Credit Portal' : 'Back to Credit Services' ?></span>
          </a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__, 2) . '/inc/layout/footer.php'; ?>
