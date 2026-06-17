/**
 * Advanced Analytics Dashboard UI Polish
 * Handles tooltips, animations, and chart interactions.
 */
define(['jquery'], function($) {
    return {
        init: function() {
            // 1. Initialize Bootstrap Tooltips (Supports both BS4 and BS5)
            if (typeof $.fn.tooltip !== 'undefined') {
                $('[data-toggle="tooltip"]').tooltip({
                    trigger: 'hover',
                    animation: true
                });
                $('[data-bs-toggle="tooltip"]').tooltip({
                    trigger: 'hover',
                    animation: true
                });
            }

            // 2. Smooth Hover Effects for Dashboard Cards
            $('.card.shadow-sm').on('mouseenter', function() {
                $(this).removeClass('shadow-sm').addClass('shadow');
                $(this).css({
                    'transition': 'box-shadow 0.3s ease-in-out, transform 0.3s ease-in-out',
                    'transform': 'translateY(-2px)'
                });
            }).on('mouseleave', function() {
                $(this).removeClass('shadow').addClass('shadow-sm');
                $(this).css('transform', 'translateY(0)');
            });

            // 3. Smooth scrolling for internal anchor links (like accordions)
            $('a[href^="#"]').on('click', function(event) {
                var target = $(this.getAttribute('href'));
                if (target.length && !$(this).attr('data-toggle') && !$(this).attr('data-bs-toggle')) {
                    event.preventDefault();
                    $('html, body').stop().animate({
                        scrollTop: target.offset().top - 70 // Offset for sticky navbars
                    }, 500);
                }
            });
        }
    };
});