<?php
/**
 * XDS Zimbabwe — Reusable Public Paynow Checkout Modal Partial
 * Module: inc/paynow/checkout-modal.php
 *
 * Expects:
 *   $checkoutServices   array  Active billable services from xds_get_billable_services()
 *   $paynowCurrencies   array  Active Paynow currencies from xds_get_active_paynow_currencies()
 *   $checkoutSourcePage string Source identifier (e.g. 'credit-information')
 */

declare(strict_types=1);

if (empty($paynowCurrencies) || empty($checkoutServices)) {
    return;
}

$defaultCurrency    = $paynowCurrencies[0];
$checkoutSourcePage = $checkoutSourcePage ?? 'credit-information';
$servicesPayload    = array_map(static function (array $svc): array {
    return [
        'id'          => (int)$svc['id'],
        'code'        => (string)$svc['service_code'],
        'category'    => (string)$svc['category'],
        'title'       => (string)$svc['title'],
        'description' => (string)$svc['description'],
        'price_usd'   => (float)$svc['price_usd'],
        'price_zig'   => (float)$svc['price_zig'],
    ];
}, $checkoutServices);
?>
<div id="paynow-checkout-modal" class="xds-modal" role="dialog" aria-modal="true" aria-labelledby="paynow-modal-title" aria-hidden="true">
  <div class="xds-modal-dialog paynow-modal-dialog">
    <div class="xds-modal-header">
      <div>
        <h3 id="paynow-modal-title" style="margin-bottom:4px;">Order &amp; Pay Online (Paynow Zimbabwe)</h3>
        <p style="margin-bottom:0;font-size:0.88rem;">Select a bureau service, choose USD or ZiG, and pay securely via Paynow.</p>
      </div>
      <button type="button" class="icon-control-btn" data-modal-close aria-label="Close checkout modal">
        <i data-lucide="x"></i>
      </button>
    </div>

    <form
      id="xds-paynow-checkout-form"
      data-paynow-checkout-form
      data-services="<?= e(json_encode($servicesPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
      data-currencies="<?= e(json_encode(array_values($paynowCurrencies))) ?>"
      novalidate
    >
      <input type="hidden" name="csrf_token" value="<?= e(xds_csrf_token()) ?>">
      <input type="hidden" name="source_page" value="<?= e($checkoutSourcePage) ?>">
      <input type="hidden" name="currency" value="<?= e($defaultCurrency) ?>" data-pn-currency-input>
      <div style="position:absolute;left:-9999px;" aria-hidden="true">
        <label for="pn-website-url">Website</label>
        <input id="pn-website-url" name="website_url" type="text" tabindex="-1" autocomplete="off">
      </div>

      <div class="form-alert" data-pn-alert role="status" aria-live="polite"></div>

      <div data-pn-form-body>
        <div class="paynow-currency-bar">
          <span class="paynow-bar-label">Settlement Currency</span>
          <div class="paynow-pill-group" role="radiogroup" aria-label="Select payment currency">
            <?php foreach ($paynowCurrencies as $idx => $cur): ?>
            <button
              type="button"
              class="paynow-pill<?= $idx === 0 ? ' is-active' : '' ?>"
              data-pn-currency-btn="<?= e($cur) ?>"
              aria-pressed="<?= $idx === 0 ? 'true' : 'false' ?>"
            >
              <?= e($cur) ?>
            </button>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label for="pn-service">Bureau Service <span class="required-star">*</span></label>
            <select id="pn-service" name="service_id" class="form-control" data-pn-service-select required>
              <?php foreach ($servicesPayload as $svc): ?>
              <option value="<?= (int)$svc['id'] ?>"><?= e($svc['title']) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="field-error" data-pn-error="service_id"></span>
          </div>

          <div class="form-group">
            <label for="pn-qty">Quantity</label>
            <input id="pn-qty" name="quantity" type="number" min="1" max="20" value="1" class="form-control" data-pn-qty-input>
          </div>
        </div>

        <p class="paynow-service-desc" data-pn-service-desc></p>

        <div class="paynow-total-strip">
          <span>Total Payable</span>
          <strong data-pn-total-display><?= e($defaultCurrency) ?> 0.00</strong>
        </div>

        <div class="form-group">
          <label for="pn-channel">Payment Method <span class="required-star">*</span></label>
          <select id="pn-channel" name="channel" class="form-control" data-pn-channel-select>
            <option value="web">Paynow Hosted Checkout (Visa / MasterCard / ZimSwitch / EcoCash / OneMoney)</option>
            <option value="ecocash">EcoCash Express (Instant USSD Push — 077 / 078)</option>
            <option value="onemoney">OneMoney Express (Instant USSD Push — 071)</option>
            <option value="innbucks">InnBucks Express (Authorization Code)</option>
          </select>
        </div>

        <div class="form-group" data-pn-mobile-wrap style="display:none;">
          <label for="pn-payer-phone">Mobile Wallet Number <span class="required-star">*</span></label>
          <input id="pn-payer-phone" name="payer_phone" type="tel" class="form-control" placeholder="e.g. 0771234567">
          <span class="field-error" data-pn-error="payer_phone"></span>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label for="pn-name">Full Name <span class="required-star">*</span></label>
            <input id="pn-name" name="customer_name" type="text" class="form-control" required placeholder="Full name or contact person">
            <span class="field-error" data-pn-error="customer_name"></span>
          </div>
          <div class="form-group">
            <label for="pn-email">Receipt Email <span class="required-star">*</span></label>
            <input id="pn-email" name="customer_email" type="email" class="form-control" required placeholder="you@example.com">
            <span class="field-error" data-pn-error="customer_email"></span>
          </div>
        </div>

        <div class="form-grid-2">
          <div class="form-group">
            <label for="pn-phone">Contact Phone</label>
            <input id="pn-phone" name="customer_phone" type="tel" class="form-control" placeholder="+263 7...">
          </div>
          <div class="form-group">
            <label for="pn-org">Company / Organisation (Optional)</label>
            <input id="pn-org" name="organization" type="text" class="form-control" placeholder="Institution or company">
          </div>
        </div>

        <div class="form-group">
          <label for="pn-notes">Reference / Report Details (Optional)</label>
          <textarea id="pn-notes" name="customer_notes" class="form-control" rows="2" placeholder="National ID / company name or any delivery notes for our Harare desk..."></textarea>
          <span class="field-error" data-pn-error="customer_notes"></span>
        </div>

        <button type="submit" class="btn btn-lime" style="width:100%;" data-pn-submit>
          <i data-lucide="credit-card"></i>
          <span>Proceed to Paynow</span>
        </button>
      </div>

      <div class="paynow-express-panel" data-pn-express-stage style="display:none;"></div>
    </form>
  </div>
</div>
