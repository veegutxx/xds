<?php
/**
 * XDS Zimbabwe CMS — Billing & Paynow Gateway (`/cms/billing/`)
 */
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/inc/cms/layout.php';

xds_cms_render_shell('billing', 'Billing & Paynow', [
    ['label' => 'CMS', 'href' => xds_url('cms/')],
    ['label' => 'Billing & Paynow', 'href' => null],
]);
