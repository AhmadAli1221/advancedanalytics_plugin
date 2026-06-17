/**
 * Advanced Analytics Master PDF Export Engine
 * Fetches compiled HTML report from the server and generates a multi-page PDF.
 *
 * @module     local_advancedanalytics/export
 */
define(['jquery'], function($) {

    /**
     * Sends AJAX request to get the HTML, then runs html2pdf.
     *
     * @param {string} filename The base filename for the PDF.
     * @param {object} btn The jQuery button object to reset state.
     * @param {string} originalText The original text of the button.
     */
    function fetchAndGeneratePDF(filename, btn, originalText) {
        $.ajax({
            url: M.cfg.wwwroot + '/local/advancedanalytics/ajax_report.php',
            method: 'POST',
            data: { sesskey: M.cfg.sesskey },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {

                    var opt = {
                        margin: 0.5,
                        filename: filename + '_' + new Date().getTime() + '.pdf',
                        image: {type: 'jpeg', quality: 0.98},
                        html2canvas: {scale: 2, useCORS: true, logging: false},
                        jsPDF: {unit: 'in', format: 'a4', orientation: 'portrait'},
                        pagebreak: { mode: 'css', before: '.page-break' }
                    };

                    window.html2pdf().set(opt).from(response.html).save().then(function() {
                        btn.html(originalText).prop('disabled', false);
                    });

                } else {
                    // NEW: Print the exact error message returned from the server
                    alert('Report Error: ' + (response.message || 'Unknown server error.'));
                    btn.html(originalText).prop('disabled', false);
                }
            },
            error: function() {
                alert('Server error while fetching report data.');
                btn.html(originalText).prop('disabled', false);
            }
        });
    }

    return {
        /**
         * Initialize the export engine.
         *
         * @param {string} targetId (No longer used)
         * @param {string} filename The base filename for the PDF.
         */
        init: function(targetId, filename) {
            $('#export-pdf-btn').on('click', function(e) {
                e.preventDefault();

                var btn = $(this);
                var originalText = btn.html();
                btn.html('⏳ Compiling Report Data...');
                btn.prop('disabled', true);

                if (typeof window.html2pdf === 'undefined') {
                    var tempDefine = window.define;
                    window.define = undefined;

                    var script = document.createElement('script');
                    script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
                    script.onload = function() {
                        window.define = tempDefine;
                        fetchAndGeneratePDF(filename, btn, originalText);
                    };
                    script.onerror = function() {
                        window.define = tempDefine;
                        alert('Failed to load PDF engine. Check your connection or adblocker.');
                        btn.html(originalText).prop('disabled', false);
                    };
                    document.head.appendChild(script);
                } else {
                    fetchAndGeneratePDF(filename, btn, originalText);
                }
            });
        }
    };
});