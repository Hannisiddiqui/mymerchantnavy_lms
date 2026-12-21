<?php
/**
 * Plugin Name: MMN Bug Catcher
 * Description: Sends script errors on this website to the LMS admin's Bug Catcher. Delete this file to stop.
 */

if (! defined('ABSPATH')) {
    exit;
}

add_action('wp_head', function () {
    ?>
    <script>
    (function () {
        var sent = {}, count = 0;
        function report(message, detail) {
            if (!message || message === 'Script error.' || sent[message] || count >= 5 || !navigator.sendBeacon) { return; }
            sent[message] = 1; count++;
            navigator.sendBeacon('https://api.mymerchantnavy.com/api/v1/errors', JSON.stringify({ source: 'website', message: String(message), detail: detail, url: location.href }));
        }
        addEventListener('error', function (e) { report(e.message, e.error && e.error.stack); });
        addEventListener('unhandledrejection', function (e) { report(e.reason && e.reason.message || String(e.reason), e.reason && e.reason.stack); });
    })();
    </script>
    <?php
}, 0);
