<?php
/**
 * Plugin Name: MMN ₹1 mock test offer
 * Description: Banner above the header that leads to the prices on /mock-test-trial/. The page's own buttons pay through MMN LMS Sync. Delete this file to remove the banner.
 */

if (! defined('ABSPATH')) {
    exit;
}

/** True only when the plugin can actually sell this product (connected, priced, payment keys set). */
function mmn_mock_offer_sells($id)
{
    if (! function_exists('mmn_lms_products') || ! mmn_lms_ready() || ! mmn_lms_razorpay_ready()) {
        return false;
    }

    return isset(mmn_lms_products()[$id]);
}

add_action('wp_body_open', function () {
    if (! mmn_mock_offer_sells('imucet-mock-1') && ! mmn_mock_offer_sells('gp-rating-mock-1')) {
        return;
    }
    ?>
    <div class="mmn-offer-bar" role="region" aria-label="Mock test offer">
        <span><strong>₹1 Mock Test</strong> &middot; IMU-CET and GP Rating</span>
        <a href="<?php echo esc_url(home_url('/mock-test-trial/?go=plans')); ?>">Start for ₹1</a>
        <button type="button" class="mmn-offer-close" aria-label="Close this offer">&times;</button>
    </div>
    <style>
    .mmn-offer-bar{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;justify-content:center;padding:10px 16px;background:#0b1e3d;color:#fff;font:600 15px/1.4 system-ui,sans-serif;text-align:center;position:relative;z-index:100}
    .mmn-offer-bar strong{color:#ffd92f}
    .mmn-offer-bar a,.mmn-offer-bar a:hover{display:inline-flex;align-items:center;min-height:40px;background:#ffd92f;color:#0b1e3d;border-radius:8px;padding:0 20px;font-weight:800;font-size:14px;text-decoration:none}
    .mmn-offer-bar{padding-right:52px;padding-left:52px}
    .mmn-offer-bar .mmn-offer-close,.mmn-offer-bar .mmn-offer-close:hover{position:absolute;right:8px;top:50%;transform:translateY(-50%);width:36px;height:36px;padding:0;background:none;border:0;border-radius:6px;color:#fff;font-size:24px;line-height:1;cursor:pointer}
    </style>
    <script>
    (function () {
        // Closed stays closed for 7 days on this browser.
        var bar = document.querySelector('.mmn-offer-bar'), key = 'mmnOfferClosed';
        try { if (Date.now() - Number(localStorage.getItem(key)) < 6048e5) { bar.remove(); return; } } catch (e) {}
        bar.querySelector('.mmn-offer-close').addEventListener('click', function () {
            bar.remove();
            try { localStorage.setItem(key, Date.now()); } catch (e) {}
        });
    })();
    </script>
    <?php
}, 5);

// Arriving from the banner: glide down to the prices once the page has loaded.
add_action('wp_footer', function () {
    if (! is_page('mock-test-trial')) {
        return;
    }
    ?>
    <script>
    window.addEventListener('load', function () {
        var plans = document.getElementById('mmn-trial-plans');
        if (!plans || new URLSearchParams(location.search).get('go') !== 'plans') { return; }
        var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        setTimeout(function () { plans.scrollIntoView({ behavior: still ? 'auto' : 'smooth' }); }, 300);
    });
    </script>
    <?php
});
