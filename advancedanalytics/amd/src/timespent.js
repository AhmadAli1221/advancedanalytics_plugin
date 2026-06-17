/**
 * Advanced Analytics Time Tracker
 * Pings the server to accumulate active time.
 *
 * @module     local_advancedanalytics/timespent
 */
define(['jquery'], function($) {
    return {
        /**
         * Initialize the time tracker.
         *
         * @param {number} courseid The current course ID (0 for global).
         */
        init: function(courseid) {
            var maxIdle = 300; // 5 minutes
            var pingInterval = 10;
            var idleSeconds = 0;
            var isIdle = false;

            // Reset idle timer on physical activity
            $(document).on('mousemove keydown scroll click', function() {
                idleSeconds = 0;
                if (isIdle) {
                    isIdle = false;
                    $('#tracker-status').removeClass('badge-warning').addClass('badge-success').text('Active');
                }
            });

            setInterval(function() {
                idleSeconds += 1;
                if (idleSeconds >= maxIdle) {
                    isIdle = true;
                    $('#tracker-status').removeClass('badge-success').addClass('badge-warning').text('Idle - Paused');
                }
            }, 1000);

            setInterval(function() {
                if (isIdle || document.hidden) {
                    return;
                }

                $.ajax({
                    url: M.cfg.wwwroot + '/local/advancedanalytics/ping.php',
                    method: 'POST',
                    data: { courseid: courseid },
                    dataType: 'json',
                    success: function(response) {
                        // Response is already a parsed object, no JSON.parse needed
                        if (response && response.status === 'success') {
                            $('#live-time-spent-display').text(response.total_seconds + ' seconds');
                        }
                    },
                    error: function() {
                        // Silent fail to avoid disrupting the user UI
                    }
                });
            }, pingInterval * 1000);
        }
    };
});