@if((bool) \App\Facades\Settings::get('brand.custom_paw_cursor', false))
    @php
        $darkgreenCursorUrl = \App\Services\MediaManager::cursorDarkgreenUrl();
        $whiteCursorUrl = \App\Services\MediaManager::cursorWhiteUrl();
    @endphp

    {{-- Fallback: ensure styles are loaded if custom-cursor-head was not included in <head> --}}
    @if(empty($__pawHavenCursorHeadRendered))
        @include('partials.custom-cursor-head')
    @endif

    {{-- Custom Paw Cursor Container (Placed in <body>, Pointer-Events None, Accessible Hidden) --}}
    <div id="pawhaven-cursor-container" aria-hidden="true">
        <div id="pawhaven-cursor-follower">
            <img id="pawhaven-cursor-darkgreen" src="{{ $darkgreenCursorUrl }}" alt="" width="32" height="32" class="paw-cursor-img" loading="eager">
            <img id="pawhaven-cursor-white" src="{{ $whiteCursorUrl }}" alt="" width="32" height="32" class="paw-cursor-img" style="display:none" loading="eager">
        </div>
    </div>

    <script id="pawhaven-custom-cursor-script">
        (function() {
            if (window.__pawHavenCursorLoaded) return;
            window.__pawHavenCursorLoaded = true;

            // Strict check: Only activate on fine-pointer devices with hover capability (desktop mouse/trackpad)
            var hasFinePointer = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
            if (!hasFinePointer) return;

            var container = document.getElementById('pawhaven-cursor-container');
            var follower = document.getElementById('pawhaven-cursor-follower');
            var imgDarkgreen = document.getElementById('pawhaven-cursor-darkgreen');
            var imgWhite = document.getElementById('pawhaven-cursor-white');

            if (!container || !follower || !imgDarkgreen || !imgWhite) return;

            // Activate cursor hiding class on html element now that follower is verified in DOM
            document.documentElement.classList.add('paw-cursor-active');

            var lastX = -100;
            var lastY = -100;
            var isInside = false;
            var activeVariant = 'darkgreen'; // 'darkgreen' (light backgrounds) or 'white' (dark backgrounds)
            var scheduledFrame = null;

            // Linearize sRGB channel for relative luminance calculation
            function linearize(val) {
                var s = val / 255;
                return s <= 0.04045 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
            }

            // Calculate WCAG relative luminance
            function getLuminance(r, g, b) {
                return 0.2126 * linearize(r) + 0.7152 * linearize(g) + 0.0722 * linearize(b);
            }

            // Resolve effective background color at screen coordinates (accounting for alpha and nesting)
            function getEffectiveBackground(x, y) {
                if (x < 0 || y < 0 || x > window.innerWidth || y > window.innerHeight) {
                    return { r: 250, g: 248, b: 242 }; // Default light
                }

                var el = document.elementFromPoint(x, y);
                if (!el) return { r: 250, g: 248, b: 242 };

                // Fast path for text inputs / editable fields / text-cursor targets
                var isText = (el.tagName === 'INPUT' && !['button', 'submit', 'checkbox', 'radio', 'file', 'color', 'range'].includes(el.type)) ||
                             el.tagName === 'TEXTAREA' ||
                             el.isContentEditable ||
                             (el.closest && el.closest('input, textarea, [contenteditable="true"]'));

                if (!isText) {
                    try {
                        var initialStyle = window.getComputedStyle(el);
                        if (initialStyle && initialStyle.cursor === 'text') {
                            isText = true;
                        }
                    } catch (e) {}
                }

                if (isText) {
                    return { isTextTarget: true, r: 255, g: 255, b: 255 };
                }

                var r = 0, g = 0, b = 0, a = 0;
                var curr = el;
                var depth = 0;

                while (curr && curr !== document && depth < 20) {
                    depth++;

                    // Fast check for known dark brand containers
                    if (curr.classList) {
                        if (curr.classList.contains('bg-[#0F2A20]') ||
                            curr.classList.contains('bg-[#173F32]') ||
                            curr.classList.contains('bg-[#1B2E24]') ||
                            curr.classList.contains('bg-black') ||
                            curr.classList.contains('dark') ||
                            curr.classList.contains('tile') && curr.classList.contains('dk')) {
                            return { r: 15, g: 42, b: 32 }; // Dark forest green
                        }
                    }

                    var style = window.getComputedStyle(curr);
                    var bg = style.backgroundColor;

                    if (bg && bg !== 'transparent' && bg !== 'rgba(0, 0, 0, 0)') {
                        var match = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
                        if (match) {
                            var elR = parseInt(match[1], 10);
                            var elG = parseInt(match[2], 10);
                            var elB = parseInt(match[3], 10);
                            var elA = match[4] !== undefined ? parseFloat(match[4]) : 1;

                            if (elA > 0) {
                                if (a === 0) {
                                    r = elR; g = elG; b = elB; a = elA;
                                } else {
                                    var outA = elA + a * (1 - elA);
                                    r = Math.round((elR * elA + r * a * (1 - elA)) / (outA || 1));
                                    g = Math.round((elG * elA + g * a * (1 - elA)) / (outA || 1));
                                    b = Math.round((elB * elA + b * a * (1 - elA)) / (outA || 1));
                                    a = outA;
                                }

                                if (a >= 0.92) {
                                    return { r: r, g: g, b: b };
                                }
                            }
                        }
                    }

                    // Fallback for background images / gradients with white text
                    var bgImg = style.backgroundImage;
                    if (bgImg && bgImg !== 'none') {
                        var textColor = style.color;
                        if (textColor && (textColor.indexOf('255, 255, 255') !== -1 || textColor === '#fff' || textColor === 'white')) {
                            return { r: 23, g: 63, b: 50 }; // Dark section fallback
                        }
                    }

                    curr = curr.parentElement;
                }

                // If partially transparent at body level, composite over light page default (#FAF8F2)
                return { r: r * a + 250 * (1 - a), g: g * a + 248 * (1 - a), b: b * a + 242 * (1 - a) };
            }

            // Contrast evaluation & variant switching
            function evaluateContrast() {
                scheduledFrame = null;
                if (!isInside || lastX < 0 || lastY < 0) return;

                var bgInfo = getEffectiveBackground(lastX, lastY);

                if (bgInfo.isTextTarget) {
                    follower.classList.add('is-text-mode');
                    return;
                } else {
                    follower.classList.remove('is-text-mode');
                }

                // Calculate relative luminance. Threshold is 0.38:
                // Dark surfaces (< 0.38) -> White Paw
                // Light surfaces (>= 0.38) -> Dark Green Paw
                var lum = getLuminance(bgInfo.r, bgInfo.g, bgInfo.b);
                var targetVariant = lum < 0.38 ? 'white' : 'darkgreen';

                if (targetVariant !== activeVariant) {
                    activeVariant = targetVariant;
                    if (targetVariant === 'white') {
                        imgWhite.style.display = 'block';
                        imgDarkgreen.style.display = 'none';
                    } else {
                        imgDarkgreen.style.display = 'block';
                        imgWhite.style.display = 'none';
                    }
                }
            }

            function requestContrastCheck() {
                if (scheduledFrame === null) {
                    scheduledFrame = window.requestAnimationFrame(evaluateContrast);
                }
            }

            // Pointer position update
            function updatePosition(x, y) {
                lastX = x;
                lastY = y;
                // Top-left hotspot offset (4px, 4px) aligns with the top-left toe pad
                follower.style.transform = 'translate3d(' + (x - 4) + 'px, ' + (y - 4) + 'px, 0)';

                if (!isInside) {
                    isInside = true;
                    follower.classList.add('is-visible');
                    follower.classList.remove('is-hidden');
                }

                requestContrastCheck();
            }

            // Event Listeners
            window.addEventListener('pointermove', function(e) {
                if (e.pointerType === 'touch') return;
                updatePosition(e.clientX, e.clientY);
            }, { passive: true });

            window.addEventListener('pointerdown', function(e) {
                if (e.pointerType === 'touch') return;
                follower.classList.add('is-interacting');
            }, { passive: true });

            window.addEventListener('pointerup', function(e) {
                if (e.pointerType === 'touch') return;
                follower.classList.remove('is-interacting');
            }, { passive: true });

            document.addEventListener('mouseleave', function() {
                isInside = false;
                follower.classList.remove('is-visible');
                follower.classList.add('is-hidden');
            });

            document.addEventListener('mouseenter', function() {
                isInside = true;
                follower.classList.add('is-visible');
                follower.classList.remove('is-hidden');
            });

            // Re-evaluate on scroll (capture: true catches window AND nested scrollable containers like admin sidebar)
            window.addEventListener('scroll', function() {
                if (isInside) requestContrastCheck();
            }, { passive: true, capture: true });

            // Re-evaluate on window resize
            window.addEventListener('resize', function() {
                if (isInside) requestContrastCheck();
            }, { passive: true });

            // Safe MutationObserver lifecycle (Task 3)
            if (window.MutationObserver && document.body) {
                var observer = new MutationObserver(function(mutations) {
                    if (!isInside) return;
                    var needsCheck = false;
                    for (var i = 0; i < mutations.length; i++) {
                        var target = mutations[i].target;
                        // Avoid observer loops caused by the cursor's own DOM updates
                        if (target === container || (container && container.contains(target))) {
                            continue;
                        }
                        needsCheck = true;
                        break;
                    }
                    if (needsCheck) {
                        requestContrastCheck();
                    }
                });
                observer.observe(document.body, {
                    attributes: true,
                    childList: true,
                    subtree: true,
                    attributeFilter: ['class', 'style']
                });
            }
        })();
    </script>
@endif
