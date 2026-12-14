<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/inc/config/index.php';

$user      = xds_require_login();
$system    = xds_get_system();
$csrf      = xds_csrf_token();
$echeckUrl = 'https://www.xds.co.zw/echeck/';
$creditSvc = xds_fetch_single_table('page_credit_services', 'page_credit_services');
$offerings = xds_decode_json($creditSvc['offerings_json'] ?? null);

$paynowCurrencies   = xds_get_active_paynow_currencies();
$subscriberServices = xds_get_billable_services('subscriber');
$subServicesJson    = array_map(static function (array $svc): array {
    return [
        'id'          => (int)$svc['id'],
        'code'        => (string)$svc['service_code'],
        'category'    => (string)$svc['category'],
        'title'       => (string)$svc['title'],
        'description' => (string)$svc['description'],
        'price_usd'   => (float)$svc['price_usd'],
        'price_zig'   => (float)$svc['price_zig'],
    ];
}, $subscriberServices);

$myOrders = [];
$pdo = xds_db();
if ($pdo !== null) {
    try {
        $ordStmt = $pdo->prepare(
            'SELECT `id`, `order_reference`, `receipt_token`, `currency`, `total_amount`, `status`, `items_snapshot_json`, `paid_at`, `created_at`
             FROM `service_orders`
             WHERE `portal_user_id` = :uid
             ORDER BY `created_at` DESC
             LIMIT 20'
        );
        $ordStmt->execute([':uid' => (int)$user['id']]);
        $myOrders = $ordStmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('[XDS Credit Portal Orders] ' . $e->getMessage());
    }
}

$initials = '';
foreach (preg_split('/\s+/', trim((string)$user['full_name'])) ?: [] as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
    if (strlen($initials) >= 2) break;
}
$initials = $initials ?: 'XS';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Credit Service Portal | XDS Zimbabwe</title>
  <link rel="icon" type="image/png" href="<?= e(xds_system_asset($system['favicon_file'])) ?>">
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('xds-theme');
        var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.setAttribute('data-theme', saved === 'dark' || saved === 'light' ? saved : (prefersDark ? 'dark' : 'light'));
      } catch (e) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(ASSETS_CSS_URL . 'cms.css') ?>">
</head>
<body class="cms-body">
  <div class="cms-layout">
    <aside class="cms-sidebar" id="cms-sidebar" aria-label="Credit Portal Navigation">
      <div class="cms-sidebar-header">
        <a href="<?= e(xds_url('credit-portal/')) ?>" class="portal-brand-link">
          <img src="<?= e(xds_system_asset($system['logo_file'])) ?>" alt="XDS Zimbabwe" style="height:36px;width:auto;">
        </a>
        <button type="button" class="cms-bare-icon-btn cms-mobile-only" data-sidebar-close aria-label="Close sidebar">
          <i data-lucide="x" stroke-width="2.4"></i>
        </button>
      </div>

      <div class="cms-sidebar-scroll">
        <div class="cms-nav-group">
          <div class="cms-nav-label">Credit Bureau</div>
          <a href="#bureau-overview" class="cms-nav-item is-active"><i data-lucide="layout-grid"></i><span>Dashboard</span></a>
          <a href="#order-bureau-services" class="cms-nav-item"><i data-lucide="credit-card"></i><span>Order &amp; Pay Online</span></a>
          <a href="#my-orders" class="cms-nav-item"><i data-lucide="receipt"></i><span>My Orders</span></a>
          <a href="#enquiry-request" class="cms-nav-item"><i data-lucide="file-search"></i><span>Submit Enquiry</span></a>
          <a href="<?= e(xds_url('products/credit-information/')) ?>" target="_blank" class="cms-nav-item"><i data-lucide="file-spreadsheet"></i><span>Product Guide</span></a>
          <a href="<?= e($echeckUrl) ?>" target="_blank" rel="noopener noreferrer" class="cms-nav-item"><i data-lucide="shield-check"></i><span>E Check Portal</span><i data-lucide="external-link" style="width:13px;height:13px;margin-left:auto;opacity:0.6;"></i></a>
        </div>

        <div class="cms-nav-group">
          <div class="cms-nav-label">Workspace</div>
          <?php if (xds_is_admin()): ?>
          <a href="<?= e(xds_url('cms/')) ?>" class="cms-nav-item"><i data-lucide="sliders-horizontal"></i><span>Switch to CMS Portal</span></a>
          <?php endif; ?>
          <a href="<?= e(xds_url('')) ?>" class="cms-nav-item"><i data-lucide="globe"></i><span>Public Website</span></a>
          <a href="<?= e(xds_url('inc/auth/index.php?action=logout')) ?>" class="cms-nav-item"><i data-lucide="log-out"></i><span>Sign Out</span></a>
        </div>
      </div>

      <div class="cms-sidebar-footer">
        <div class="cms-user-chip">
          <span class="cms-user-avatar"><?= e($initials) ?></span>
          <div class="cms-user-meta">
            <strong><?= e($user['full_name']) ?></strong>
            <span><?= e($user['organization'] ?: 'Credit Subscriber') ?></span>
          </div>
        </div>
      </div>
    </aside>

    <div class="cms-main-wrap">
      <header class="cms-topbar">
        <div class="cms-topbar-left">
          <button type="button" class="cms-bare-icon-btn cms-mobile-only" data-sidebar-open aria-label="Open menu">
            <i data-lucide="menu" stroke-width="2.4"></i>
          </button>
          <nav class="cms-breadcrumb" aria-label="Breadcrumb">
            <a href="<?= e(xds_url('')) ?>">XDS Zimbabwe</a>
            <span>/</span>
            <span aria-current="page">Credit Service Portal</span>
          </nav>
        </div>
        <div class="cms-topbar-right">
          <a href="<?= e($echeckUrl) ?>" target="_blank" rel="noopener noreferrer" class="cms-btn cms-btn-lime cms-btn-sm">
            <span>E Check Portal</span>
            <i data-lucide="external-link"></i>
          </a>
          <button type="button" class="cms-bare-icon-btn" data-cms-theme-toggle aria-label="Toggle theme">
            <i data-lucide="sun" stroke-width="2.4" class="icon-sun"></i>
            <i data-lucide="moon" stroke-width="2.4" class="icon-moon"></i>
          </button>
          <a href="<?= e(xds_url('inc/auth/index.php?action=logout')) ?>" class="cms-btn cms-btn-ghost cms-btn-sm">
            <i data-lucide="log-out"></i>
            <span>Sign Out</span>
          </a>
        </div>
      </header>

      <main class="cms-content" id="bureau-overview">
        <div class="cms-page-head">
          <div>
            <h1>Welcome back, <?= e(explode(' ', trim((string)$user['full_name']))[0] ?: 'Subscriber') ?>!</h1>
            <p>Access XDS Zimbabwe Credit Bureau enquiries, commercial due diligence, and tracing desks.</p>
          </div>
          <span class="cms-date-pill"><i data-lucide="calendar"></i><?= e(date('d F, Y')) ?></span>
        </div>

        <div class="cms-kpi-grid">
          <div class="cms-kpi-card">
            <div class="cms-kpi-top"><span class="cms-kpi-icon"><i data-lucide="database"></i></span><span>Bureau Records</span></div>
            <div class="cms-kpi-value">2M+</div>
            <div class="cms-kpi-sub">Consumer &amp; corporate profiles</div>
          </div>
          <div class="cms-kpi-card">
            <div class="cms-kpi-top"><span class="cms-kpi-icon"><i data-lucide="building-2"></i></span><span>Data Contributors</span></div>
            <div class="cms-kpi-value">125+</div>
            <div class="cms-kpi-sub">Zimbabwean credit providers</div>
          </div>
          <div class="cms-kpi-card">
            <div class="cms-kpi-top"><span class="cms-kpi-icon"><i data-lucide="shield-check"></i></span><span>Account Role</span></div>
            <div class="cms-kpi-value" style="font-size:1.25rem;"><?= e(strtoupper(str_replace('_', ' ', (string)$user['role']))) ?></div>
            <div class="cms-kpi-sub"><?= e($user['organization'] ?: $user['email']) ?></div>
          </div>
          <div class="cms-kpi-card">
            <div class="cms-kpi-top"><span class="cms-kpi-icon"><i data-lucide="clock"></i></span><span>Support Hours</span></div>
            <div class="cms-kpi-value" style="font-size:1.2rem;">08:00 – 16:30</div>
            <div class="cms-kpi-sub">Mon–Fri Harare Support Desk</div>
          </div>
        </div>

        <div class="cms-card" style="margin-bottom:24px;">
          <div class="cms-card-header">
            <div>
              <h2>Your Credit Bureau Modules</h2>
              <p>Live service modules configured by XDS Zimbabwe.</p>
            </div>
          </div>
          <div class="cms-quick-grid">
            <?php foreach ($offerings as $off): ?>
            <div class="cms-quick-card">
              <span class="cms-kpi-icon" style="margin-bottom:12px;"><i data-lucide="<?= e($off['icon'] ?? 'file-text') ?>"></i></span>
              <h3><?= e($off['title'] ?? '') ?></h3>
              <p style="margin-bottom:12px;"><?= e($off['subtitle'] ?? '') ?></p>
              <ul style="margin:0;padding-left:18px;font-size:0.84rem;color:var(--cms-muted);display:flex;flex-direction:column;gap:4px;">
                <?php foreach (($off['items'] ?? []) as $it): ?>
                <li><?= e((string)$it) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="cms-card" id="order-bureau-services" style="margin-bottom:24px;">
          <div class="cms-card-header">
            <div>
              <h2>Order &amp; Pay for Bureau Services</h2>
              <p>Purchase commercial reports, debtor tracing, agro exposure reports, or prepaid inquiry bundles via Paynow Zimbabwe.</p>
            </div>
            <?php if (!empty($paynowCurrencies)): ?>
            <span class="cms-badge cms-badge-lime">Paynow: <?= e(implode(' / ', $paynowCurrencies)) ?></span>
            <?php else: ?>
            <span class="cms-badge cms-badge-muted">Online Payments Inactive</span>
            <?php endif; ?>
          </div>

          <?php if (empty($paynowCurrencies) || empty($subServicesJson)): ?>
            <p style="margin:0;color:var(--cms-muted);font-size:0.9rem;">
              Online Paynow settlement is not currently active for your workspace. Use the Bureau Desk Request form below or contact our Harare desk on <?= e($system['primary_phone']) ?>.
            </p>
          <?php else:
            $defaultSubCur = $paynowCurrencies[0];
          ?>
            <div id="sub-paynow-alert" class="cms-alert" role="status" aria-live="polite"></div>

            <form
              id="sub-paynow-form"
              data-services="<?= e(json_encode($subServicesJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
              novalidate
            >
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="source_page" value="credit-portal">
              <input type="hidden" name="currency" id="sub-pn-currency" value="<?= e($defaultSubCur) ?>">
              <input type="hidden" name="customer_name" value="<?= e($user['full_name']) ?>">
              <input type="hidden" name="customer_email" value="<?= e($user['email']) ?>">
              <input type="hidden" name="organization" value="<?= e($user['organization'] ?: '') ?>">

              <div id="sub-pn-form-body">
                <div class="cms-paynow-currency-bar">
                  <span style="font-weight:600;font-size:0.86rem;">Settlement Currency</span>
                  <div style="display:flex;gap:8px;">
                    <?php foreach ($paynowCurrencies as $idx => $cur): ?>
                    <button
                      type="button"
                      class="cms-btn cms-btn-sm <?= $idx === 0 ? 'cms-btn-indigo' : 'cms-btn-ghost' ?>"
                      data-sub-pn-cur="<?= e($cur) ?>"
                    ><?= e($cur) ?></button>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="cms-form-row-2">
                  <div class="cms-field">
                    <label for="sub-pn-service">Bureau Package / Service</label>
                    <select id="sub-pn-service" name="service_id" class="cms-select" required>
                      <?php foreach ($subServicesJson as $svc): ?>
                      <option value="<?= (int)$svc['id'] ?>"><?= e($svc['title']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="cms-field">
                    <label for="sub-pn-qty">Quantity</label>
                    <input id="sub-pn-qty" name="quantity" type="number" min="1" max="50" value="1" class="cms-input">
                  </div>
                </div>

                <p id="sub-pn-desc" style="margin:-6px 0 14px;font-size:0.84rem;color:var(--cms-muted);"></p>

                <div class="cms-paynow-total-strip">
                  <span>Order Total</span>
                  <strong id="sub-pn-total"><?= e($defaultSubCur) ?> 0.00</strong>
                </div>

                <div class="cms-form-row-2">
                  <div class="cms-field">
                    <label for="sub-pn-channel">Payment Method</label>
                    <select id="sub-pn-channel" name="channel" class="cms-select">
                      <option value="web">Paynow Hosted Checkout (Card / ZimSwitch / EcoCash / OneMoney)</option>
                      <option value="ecocash">EcoCash Express (USSD Push — 077 / 078)</option>
                      <option value="onemoney">OneMoney Express (USSD Push — 071)</option>
                      <option value="innbucks">InnBucks Express (Authorization Code)</option>
                    </select>
                  </div>
                  <div class="cms-field" id="sub-pn-phone-wrap" style="display:none;">
                    <label for="sub-pn-phone">Mobile Wallet Number</label>
                    <input id="sub-pn-phone" name="payer_phone" type="tel" class="cms-input" placeholder="e.g. 0771234567">
                  </div>
                </div>

                <div class="cms-field">
                  <label for="sub-pn-notes">Reference / Subject Details (Optional)</label>
                  <textarea id="sub-pn-notes" name="customer_notes" class="cms-textarea" rows="2" placeholder="Specify target company name, batch reference, or delivery instructions..."></textarea>
                </div>

                <button type="submit" id="sub-pn-submit" class="cms-btn cms-btn-lime">
                  <i data-lucide="credit-card"></i>
                  <span>Pay Now via Paynow</span>
                </button>
              </div>

              <div id="sub-pn-express-box" class="cms-paynow-express-box" style="display:none;"></div>
            </form>
          <?php endif; ?>
        </div>

        <div class="cms-card" id="my-orders" style="margin-bottom:24px;">
          <div class="cms-card-header">
            <div>
              <h2>My Orders &amp; Receipts</h2>
              <p>Recent bureau service orders linked to <?= e($user['email']) ?>.</p>
            </div>
          </div>
          <div class="cms-table-wrap">
            <table class="cms-table">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Services</th>
                  <th>Amount</th>
                  <th>Status</th>
                  <th>Date</th>
                  <th>Receipt</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($myOrders)): ?>
                <tr>
                  <td colspan="6" style="text-align:center;color:var(--cms-muted);padding:20px;">No online orders placed yet.</td>
                </tr>
                <?php else: foreach ($myOrders as $ord):
                  $oItems = xds_decode_json($ord['items_snapshot_json'] ?? null, []);
                  $oTitles = implode(', ', array_map(static fn($i) => ((int)($i['quantity'] ?? 1) > 1 ? $i['quantity'] . 'x ' : '') . ($i['title'] ?? 'Service'), $oItems));
                  $st = (string)$ord['status'];
                  $badgeCls = match ($st) {
                      'paid', 'fulfilled' => 'cms-badge-lime',
                      'pending'           => 'cms-badge-amber',
                      'refunded'          => 'cms-badge-indigo',
                      default             => 'cms-badge-muted',
                  };
                  $receiptHref = xds_url('payment/return/?ref=' . rawurlencode((string)$ord['order_reference']) . '&token=' . rawurlencode((string)$ord['receipt_token']));
                ?>
                <tr>
                  <td><strong><?= e($ord['order_reference']) ?></strong></td>
                  <td><?= e($oTitles ?: 'Bureau Service') ?></td>
                  <td><strong><?= e($ord['currency']) ?> <?= e(number_format((float)$ord['total_amount'], 2)) ?></strong></td>
                  <td><span class="cms-badge <?= e($badgeCls) ?>"><?= e($st) ?></span></td>
                  <td style="font-size:0.8rem;color:var(--cms-muted);"><?= e((string)$ord['created_at']) ?></td>
                  <td>
                    <a href="<?= e($receiptHref) ?>" class="cms-btn cms-btn-ghost cms-btn-sm">View</a>
                  </td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="cms-card" id="enquiry-request">
          <div class="cms-card-header">
            <div>
              <h2>Submit Bureau Desk Request</h2>
              <p>Request batch credit analytics, commercial reports, tracing support, or API credentials.</p>
            </div>
          </div>
          <div id="sub-alert" class="cms-alert" role="status"></div>
          <form id="sub-request-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="source_page" value="credit-portal">
            <?php
              $parts = preg_split('/\s+/', trim((string)$user['full_name']), 2) ?: ['', ''];
              $fn = $parts[0] ?? 'Subscriber';
              $ln = $parts[1] ?? 'User';
            ?>
            <input type="hidden" name="firstname" value="<?= e($fn) ?>">
            <input type="hidden" name="lastname" value="<?= e($ln) ?>">
            <input type="hidden" name="email" value="<?= e($user['email']) ?>">
            <input type="hidden" name="company" value="<?= e($user['organization'] ?: '') ?>">

            <div class="cms-form-row-2">
              <div class="cms-field">
                <label for="sub-need">Service Category</label>
                <select id="sub-need" name="need_category" class="cms-input" required>
                  <option value="Credit Information Services / Bureau Subscription">Consumer Credit Profile Batch</option>
                  <option value="Commercial Reports & Collections Tracing">Commercial Report / Director KYC</option>
                  <option value="Agricultural Services & Agro Credit Scoring">Agro Credit Exposure / Alerts</option>
                  <option value="Data Dispute / Profile Query">Data Submission / Dispute Support</option>
                </select>
              </div>
              <div class="cms-field">
                <label for="sub-phone">Direct Phone</label>
                <input id="sub-phone" name="phone" type="tel" class="cms-input" placeholder="+263 242 ...">
              </div>
            </div>
            <div class="cms-field">
              <label for="sub-msg">Request Details</label>
              <textarea id="sub-msg" name="message" class="cms-input" rows="4" required placeholder="Specify account reference, report type, or support details..."></textarea>
            </div>
            <button type="submit" class="cms-btn cms-btn-lime">
              <i data-lucide="send"></i>
              <span>Submit Desk Request</span>
            </button>
          </form>
        </div>
      </main>
    </div>
  </div>

  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <script>
    (function () {
      if (window.lucide) window.lucide.createIcons();
      document.querySelectorAll('[data-cms-theme-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
          var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
          document.documentElement.setAttribute('data-theme', next);
          try { localStorage.setItem('xds-theme', next); } catch (e) {}
        });
      });
      var sb = document.getElementById('cms-sidebar');
      document.querySelectorAll('[data-sidebar-open]').forEach(function (b) { b.addEventListener('click', function () { sb.classList.add('is-open'); }); });
      document.querySelectorAll('[data-sidebar-close]').forEach(function (b) { b.addEventListener('click', function () { sb.classList.remove('is-open'); }); });

      // Subscriber Paynow Order & Checkout
      var pnForm = document.getElementById('sub-paynow-form');
      if (pnForm) {
        var services = [];
        try { services = JSON.parse(pnForm.getAttribute('data-services') || '[]'); } catch (e) {}
        var curInput = document.getElementById('sub-pn-currency');
        var svcSelect = document.getElementById('sub-pn-service');
        var qtyInput = document.getElementById('sub-pn-qty');
        var descEl = document.getElementById('sub-pn-desc');
        var totalEl = document.getElementById('sub-pn-total');
        var channelSel = document.getElementById('sub-pn-channel');
        var phoneWrap = document.getElementById('sub-pn-phone-wrap');
        var pnAlert = document.getElementById('sub-paynow-alert');
        var pnSubmit = document.getElementById('sub-pn-submit');
        var formBody = document.getElementById('sub-pn-form-body');
        var expressBox = document.getElementById('sub-pn-express-box');
        var pollTimer = null;

        function fmtPrice(cur, val) {
          return cur + ' ' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function refreshSubPricing() {
          var cur = curInput.value || 'USD';
          var selId = Number(svcSelect.value || 0);
          var qty = Math.max(1, Math.min(50, Number(qtyInput.value || 1)));

          Array.from(svcSelect.options).forEach(function (opt) {
            var s = services.find(function (x) { return Number(x.id) === Number(opt.value); });
            if (s) {
              var p = cur === 'USD' ? s.price_usd : s.price_zig;
              opt.textContent = s.title + ' — ' + fmtPrice(cur, p);
            }
          });

          var activeSvc = services.find(function (x) { return Number(x.id) === selId; }) || services[0];
          if (activeSvc) {
            var unit = cur === 'USD' ? activeSvc.price_usd : activeSvc.price_zig;
            if (descEl) descEl.textContent = activeSvc.description || '';
            if (totalEl) totalEl.textContent = fmtPrice(cur, unit * qty);
          }
        }

        document.querySelectorAll('[data-sub-pn-cur]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            curInput.value = btn.getAttribute('data-sub-pn-cur');
            document.querySelectorAll('[data-sub-pn-cur]').forEach(function (other) {
              other.className = 'cms-btn cms-btn-sm ' + (other === btn ? 'cms-btn-indigo' : 'cms-btn-ghost');
            });
            refreshSubPricing();
          });
        });

        svcSelect.addEventListener('change', refreshSubPricing);
        qtyInput.addEventListener('input', refreshSubPricing);
        channelSel.addEventListener('change', function () {
          phoneWrap.style.display = channelSel.value === 'web' ? 'none' : '';
        });
        refreshSubPricing();

        pnForm.addEventListener('submit', async function (e) {
          e.preventDefault();
          pnAlert.className = 'cms-alert';
          pnAlert.textContent = '';

          var payload = {};
          new FormData(pnForm).forEach(function (v, k) { payload[k] = v; });

          pnSubmit.disabled = true;
          pnSubmit.innerHTML = '<span>Connecting to Paynow...</span>';

          try {
            var res = await fetch(<?= json_encode(xds_url('inc/paynow/initiate.php'), JSON_UNESCAPED_SLASHES) ?>, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': payload.csrf_token || '',
                'Accept': 'application/json'
              },
              body: JSON.stringify(payload)
            });
            var data = await res.json();
            if (!res.ok || !data.ok) {
              pnAlert.className = 'cms-alert is-visible is-error';
              pnAlert.textContent = data.message || 'Could not initiate Paynow payment.';
              pnSubmit.disabled = false;
              pnSubmit.innerHTML = '<i data-lucide="credit-card"></i><span>Pay Now via Paynow</span>';
              if (window.lucide) window.lucide.createIcons();
              return;
            }

            if (data.channel === 'web' && data.browser_url) {
              pnAlert.className = 'cms-alert is-visible is-success';
              pnAlert.textContent = data.message || 'Redirecting to Paynow...';
              window.location.href = data.browser_url;
              return;
            }

            // Express mobile checkout state
            formBody.style.display = 'none';
            expressBox.style.display = 'block';
            var extraCode = data.innbucks_code
              ? '<div style="margin:12px 0;padding:12px 14px;border-radius:10px;background:var(--cms-surface);border:1px dashed var(--xds-indigo);">' +
                '<div style="font-size:0.78rem;color:var(--cms-muted);">InnBucks Authorization Code</div>' +
                '<div style="font-size:1.35rem;font-weight:800;letter-spacing:0.08em;color:var(--cms-heading);">' + data.innbucks_code + '</div>' +
                (data.innbucks_expiry ? '<div style="font-size:0.76rem;color:var(--cms-muted);">Expires: ' + data.innbucks_expiry + '</div>' : '') +
                '</div>'
              : '';
            expressBox.innerHTML =
              '<strong style="display:block;margin-bottom:6px;">Awaiting Mobile Confirmation (' + data.order_reference + ')</strong>' +
              '<p style="margin:0 0 10px;font-size:0.88rem;color:var(--cms-text-secondary);">' + (data.instructions || 'Approve the Paynow prompt on your mobile phone. We are checking payment status automatically...') + '</p>' +
              extraCode +
              '<div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;">' +
              '<a href="' + data.return_url + '" class="cms-btn cms-btn-indigo cms-btn-sm">Open Receipt Page</a>' +
              '<button type="button" class="cms-btn cms-btn-ghost cms-btn-sm" id="sub-pn-reset">New Order</button>' +
              '</div>';

            document.getElementById('sub-pn-reset').addEventListener('click', function () {
              if (pollTimer) clearInterval(pollTimer);
              expressBox.style.display = 'none';
              formBody.style.display = 'block';
              pnSubmit.disabled = false;
              pnSubmit.innerHTML = '<i data-lucide="credit-card"></i><span>Pay Now via Paynow</span>';
              if (window.lucide) window.lucide.createIcons();
            });

            var attempts = 0;
            pollTimer = setInterval(async function () {
              attempts++;
              if (attempts > 24) { clearInterval(pollTimer); return; }
              try {
                var sr = await fetch(data.status_url, { headers: { Accept: 'application/json' } });
                var sd = await sr.json();
                if (sd.ok && (sd.is_paid || sd.is_failed)) {
                  clearInterval(pollTimer);
                  window.location.href = data.return_url;
                }
              } catch (err) {}
            }, 4000);
          } catch (err) {
            pnAlert.className = 'cms-alert is-visible is-error';
            pnAlert.textContent = 'Network error while connecting to Paynow.';
            pnSubmit.disabled = false;
            pnSubmit.innerHTML = '<i data-lucide="credit-card"></i><span>Pay Now via Paynow</span>';
            if (window.lucide) window.lucide.createIcons();
          }
        });
      }

      var form = document.getElementById('sub-request-form');
      var alertBox = document.getElementById('sub-alert');
      form.addEventListener('submit', async function (e) {
        e.preventDefault();
        alertBox.className = 'cms-alert';
        var payload = {};
        new FormData(form).forEach(function (v, k) { payload[k] = v; });
        try {
          var res = await fetch(<?= json_encode(xds_url('inc/contact/index.php'), JSON_UNESCAPED_SLASHES) ?>, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': payload.csrf_token || '', 'Accept': 'application/json' },
            body: JSON.stringify(payload)
          });
          var data = await res.json();
          alertBox.className = 'cms-alert is-visible ' + (data.ok ? 'is-success' : 'is-error');
          alertBox.textContent = data.message || (data.ok ? 'Request submitted!' : 'Could not submit request.');
          if (data.ok) form.reset();
        } catch (err) {
          alertBox.className = 'cms-alert is-visible is-error';
          alertBox.textContent = 'Network error. Please try again.';
        }
      });
    })();
  </script>
</body>
</html>
