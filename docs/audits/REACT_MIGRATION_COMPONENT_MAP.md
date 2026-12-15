# PawHeaven — Flux & Livewire to React Component Replacement Map

This document maps every observed Flux UI tag/directive (`152` occurrences across `41` files), every Livewire/Volt component, and all custom interactive UI patterns to their open-source React + TypeScript replacements.

---

## 1. Complete Flux & Livewire Component Mapping

| Existing implementation | React replacement | Files affected | Complexity | Verification required |
| :--- | :--- | :--- | :--- | :--- |
| `<flux:button>` (`20x`) | Custom `<Button>` (`variant`, `size`, `loading`, `asChild`) using Tailwind + `.ph-btn` | `layouts/app/header`, `desktop-user-menu`, `pages/auth/*`, `pages/settings/*`, `auth/invitation-register`, `components/passkey-*` | Low | Visual parity, disabled/loading state, keyboard focus |
| `<flux:input>` (`16x`) | Custom `<TextInput>` + `<FieldError>` (`useForm` error binding) | `pages/auth/*`, `auth/invitation-register`, `pages/settings/⚡profile`, `⚡two-factor-setup-modal` | Low | Validation errors, `type="password"` toggle, autocomplete |
| `<flux:heading>` (`11x`), `<flux:subheading>` (`3x`), `<flux:text>` (`8x`) | `<Heading>`, `<Text>` typography components or semantic `<h1>–<h3>`, `<p>` | `pages/settings/*`, `pages/auth/*`, `components/auth-header`, `partials/settings-heading` | Low | Typography hierarchy & contrast |
| `<flux:otp>` (`2x`) | Custom accessible 6-digit `<OtpInput>` component | `pages/auth/two-factor-challenge`, `pages/settings/⚡two-factor-setup-modal` | Medium | Paste handling, auto-advance, backspace, mobile numeric keypad |
| `<flux:modal>`, `<flux:modal.trigger>`, `<flux:modal.close>` (`6x`) | `@headlessui/react` `<Dialog>` + `<DialogPanel>` | `pages/settings/⚡two-factor-setup-modal`, `⚡delete-user-modal` | Medium | Focus trap, ESC close, backdrop click, ARIA attributes |
| `<flux:dropdown>`, `<flux:menu>`, `<flux:menu.item>`, `<flux:menu.separator>`, `<flux:menu.radio.group>` (`10x`) | `@headlessui/react` `<Menu>` / `<MenuItems>` / `<MenuItem>` | `components/desktop-user-menu`, `layouts/app/header` | Medium | Keyboard navigation, outside-click close, logout POST |
| `<flux:sidebar.*>`, `<flux:header>`, `<flux:main>` (`11x`) | Custom `<AppShell>` + `<AdminSidebar>` (preserving `#0F2A20` theme) | `layouts/app/sidebar`, `layouts/app/header`, `layouts/app` | Medium | Desktop sticky sidebar, mobile/tablet drawer (`1023px`) |
| `<flux:navbar>`, `<flux:navbar.item>`, `<flux:navlist>`, `<flux:navlist.item>`, `flux/navlist/group` (`11x`) | `<NavLink>` / `<NavGroup>` wrapping Inertia `<Link>` | `layouts/app/header`, `pages/settings/layout`, `flux/navlist/group` | Low | Active route highlighting, `aria-current="page"` |
| `<flux:toast>`, `<flux:toast.group>` (`12x`) | Custom `<ToastProvider>` reading `page.props.flash` | `welcome`, `marketplace/{index,show}`, `components/storefront-layout`, `layouts/app/header` | Low | Auto-dismiss, screen-reader `role="status"`, flash parity |
| `<flux:callout>` (`2x`) | Custom `<Callout>` (`warning`/`danger`/`info`) | `pages/settings/⚡security`, `pages/settings/⚡two-factor-setup-modal` | Low | Icon + semantic alert styling |
| `<flux:avatar>`, `<flux:brand>`, `<flux:sidebar.brand>`, `<flux:sidebar.profile>` (`4x`) | Custom `<UserAvatar>` & `<BrandLogo>` | `components/desktop-user-menu`, `components/app-logo`, `layouts/app/*` | Low | Initials fallback & brand settings image |
| `<flux:icon.*>` (`9x` + 4 stub files) | `lucide-react` icons (`Check`, `Copy`, `QrCode`, `Key`, `Lock`, `ChevronRight`, `ChevronDown`, `Loader2`) | `pages/settings/*`, `components/passkey-*`, `resources/views/flux/icon/*` | Low | Icon sizing & `aria-hidden="true"` |
| `<flux:spacer>`, `<flux:separator>`, `<flux:link>` (`5x`) | Tailwind `flex-1`, `<hr>`, Inertia `<Link>` | `layouts/app/header`, `pages/auth/*`, `pages/settings/*` | Low | Spacing & focus-visible rings |
| `@fluxAppearance`, `@fluxScripts`, `Flux::classes`, `flux.css` | Theme context (`localStorage` + `<html>` class) + remove `flux.css` from `app.css` | `partials/head`, `layouts/*`, `welcome`, `marketplace/*`, `resources/css/app.css` | Low | Light/dark preference persistence without FOUC |
| `pages/settings/⚡profile`, `⚡security`, `⚡appearance`, `⚡notifications`, `⚡delete-user-*`, `⚡two-factor-*` | React pages (`Pages/Settings/*`) + standard Laravel controllers/Fortify endpoints | `routes/settings.php`, `resources/views/pages/settings/*`, `app/Livewire/Actions/Logout.php` | High | Profile update, password confirm, 2FA QR/recovery codes, account delete |
| `components/passkey-registration`, `passkey-verify` | React `<PasskeyManager>` + `<PasskeyLoginButton>` wrapping `window.Passkeys` (`@laravel/passkeys`) | `resources/js/passkeys.js`, `pages/settings/⚡security`, `pages/auth/login` | High | WebAuthn registration, verification, and error handling |

---

## 2. Custom Non-Flux Interactions Mapping

| Existing implementation | React replacement | Files affected | Complexity | Verification required |
| :--- | :--- | :--- | :--- | :--- |
| Admin Global Search (`Ctrl+K` modal + `/admin/search` fetch) | `<GlobalSearchModal>` with `keydown` listener + debounced `fetch` | `layouts/admin/global-search.blade.php` -> `Components/Admin/GlobalSearchModal.tsx` | Medium | Role-scoped results, keyboard nav, `403` isolation |
| Notification Bell (`/notifications/feed` + `/notifications` centre) | `<NotificationBell>` + `Pages/Notifications/Index.tsx` | `components/notification-bell.blade.php`, `notifications/*.blade.php` | Medium | Unread badge count, mark-read, mark-all-read, safe URL open |
| Employee Sales Desk (POS cart, coupon quote, checkout) | `Pages/Admin/SalesDesk/Index.tsx` | `resources/views/admin/sales-desk/index.blade.php` | High | Cart mutations, signature parity, UUID `submission_key` |
| Admin Orders & Two-Step Refunds (`/admin/orders/{id}`, `/admin/refunds`) | `Pages/Admin/Orders/Show.tsx` + `Pages/Admin/Refunds/Index.tsx` | `admin/orders/{index,show}.blade.php`, `admin/refunds/index.blade.php` | High | `Requested -> Approved -> Refunded / Rejected`, maker-checker, payout ref |
| Storefront, Cart & Checkout (`/`, `/shop`, `/cart`, `/marketplace`) | `Pages/Shop/*`, `Pages/Marketplace/*`, `Pages/Welcome.tsx` | `welcome.blade.php`, `shop/*`, `marketplace/*` | High | Dynamic SEO `<head>`, pricing quote signatures, stock errors |
| File Uploads (Products, Categories, Brand Logos, Pet Listings, Careers CV) | Inertia `useForm` with `FormData` (`forceFormData: true`) | `admin/products/*`, `admin/brand/*`, `seller/listings/*`, `careers/*` | Medium | MIME/size validation errors, preview, existing image preserve |
