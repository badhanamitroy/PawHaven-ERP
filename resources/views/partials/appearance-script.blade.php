@php($userAppearance = auth()->user()?->resolvedAppearancePreference() ?? 'light')
<script>
    (function () {
        var serverPreference = @json($userAppearance);
        var isValidMode = function (mode) {
            return mode === 'light' || mode === 'dark' || mode === 'system';
        };

        window.__pawhavenApplyAppearance = function (mode) {
            var target = isValidMode(mode) ? mode : serverPreference;
            var prefersDark = window.matchMedia
                ? window.matchMedia('(prefers-color-scheme: dark)').matches
                : false;
            var isDark = target === 'dark' || (target === 'system' && prefersDark);

            document.documentElement.classList.toggle('dark', isDark);
            document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';

            try {
                localStorage.setItem('flux.appearance', target);
            } catch (error) {}

            if (window.Flux && typeof window.Flux.applyAppearance === 'function') {
                window.Flux.applyAppearance(target);
            }
            if (window.$flux) {
                window.$flux.appearance = target;
            }
        };

        // The account preference is the source of truth on each new page load.
        window.__pawhavenApplyAppearance(serverPreference);

        document.addEventListener('livewire:navigated', function () {
            var storedMode = null;
            try {
                storedMode = localStorage.getItem('flux.appearance');
            } catch (error) {}
            window.__pawhavenApplyAppearance(isValidMode(storedMode) ? storedMode : serverPreference);
        });

        window.addEventListener('storage', function (event) {
            if (event.key === 'flux.appearance' && isValidMode(event.newValue)) {
                window.__pawhavenApplyAppearance(event.newValue);
            }
        });

        if (window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
                var storedMode = null;
                try {
                    storedMode = localStorage.getItem('flux.appearance');
                } catch (error) {}
                if ((isValidMode(storedMode) ? storedMode : serverPreference) === 'system') {
                    window.__pawhavenApplyAppearance('system');
                }
            });
        }
    })();
</script>
