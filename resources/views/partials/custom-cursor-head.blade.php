@if((bool) \App\Facades\Settings::get('brand.custom_paw_cursor', false))
    @php
        $darkgreenCursorUrl = \App\Services\MediaManager::cursorDarkgreenUrl();
        $whiteCursorUrl = \App\Services\MediaManager::cursorWhiteUrl();
        $__pawHavenCursorHeadRendered = true;
    @endphp

    {{-- Preload Cursor SVG Assets --}}
    <link rel="preload" href="{{ $darkgreenCursorUrl }}" as="image" type="image/svg+xml">
    <link rel="preload" href="{{ $whiteCursorUrl }}" as="image" type="image/svg+xml">

    <style id="pawhaven-custom-cursor-style">
        /* Scoped strictly to desktop fine-pointer devices; touchscreens and mobile retain 100% native interaction */
        @media (hover: hover) and (pointer: fine) {
            html.paw-cursor-active,
            html.paw-cursor-active body,
            html.paw-cursor-active a,
            html.paw-cursor-active button,
            html.paw-cursor-active [role="button"],
            html.paw-cursor-active select,
            html.paw-cursor-active summary,
            html.paw-cursor-active .btn,
            html.paw-cursor-active .chip,
            html.paw-cursor-active a *,
            html.paw-cursor-active button *,
            html.paw-cursor-active [role="button"] * {
                cursor: none !important;
            }

            /* Preserve native I-beam text selection on readable content, inputs, and textareas */
            html.paw-cursor-active input[type="text"],
            html.paw-cursor-active input[type="email"],
            html.paw-cursor-active input[type="password"],
            html.paw-cursor-active input[type="search"],
            html.paw-cursor-active input[type="tel"],
            html.paw-cursor-active input[type="number"],
            html.paw-cursor-active input[type="url"],
            html.paw-cursor-active textarea,
            html.paw-cursor-active [contenteditable="true"] {
                cursor: text !important;
            }

            /* Native disabled state */
            html.paw-cursor-active [disabled],
            html.paw-cursor-active .disabled,
            html.paw-cursor-active [aria-disabled="true"] {
                cursor: not-allowed !important;
            }

            #pawhaven-cursor-container {
                position: fixed;
                top: 0;
                left: 0;
                width: 0;
                height: 0;
                overflow: visible;
                pointer-events: none !important;
                z-index: 2147483647;
                display: block;
            }

            #pawhaven-cursor-follower {
                position: fixed;
                top: 0;
                left: 0;
                width: 32px;
                height: 32px;
                pointer-events: none !important;
                will-change: transform, opacity;
                transition: opacity 0.12s ease-out, transform 0.03s linear;
                opacity: 0;
                transform: translate3d(-100px, -100px, 0);
            }

            #pawhaven-cursor-follower.is-visible {
                opacity: 1;
            }

            #pawhaven-cursor-follower.is-hidden,
            #pawhaven-cursor-follower.is-text-mode {
                opacity: 0;
            }

            #pawhaven-cursor-follower.is-interacting {
                transform-origin: 4px 4px;
                filter: brightness(1.1);
            }

            .paw-cursor-img {
                width: 32px;
                height: 32px;
                display: block;
                pointer-events: none !important;
                user-select: none;
                -webkit-user-drag: none;
            }

            #pawhaven-cursor-darkgreen {
                filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.35));
            }

            #pawhaven-cursor-white {
                filter: drop-shadow(0 1px 3px rgba(0, 0, 0, 0.75));
            }
        }
    </style>
@endif
