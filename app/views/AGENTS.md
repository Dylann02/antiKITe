# AGENTS — Views (HTML + PHP)

Read root [AGENTS.md](../../AGENTS.md) first. Security: [SECURITY.md](../../SECURITY.md).

## Purpose

Pages are PHP templates containing ordinary HTML under `app/views/`. Keep stylesheets under `public/assets/`; do not add Twig or inline CSS.

## Conventions

1. **Engine:** Bootstrap configures Flight's native `flight\template\View` to use `.php` templates. Controllers call `$app->render('name', $data)`.
2. **Partials:** Include shared PHP partials from a page with `require __DIR__ . '/../partials/header.php'`; keep the page's data in the controller.
3. **Escaping:** PHP templates do not auto-escape. Escape every dynamic value for HTML with `htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. Never echo untrusted values directly.
4. **CSS:** Put CSS in `public/assets/` and link to it from the view. Do not add `<style>` blocks or `style` attributes.
5. **Globals:** Controllers should pass required data such as `baseUrl`, `authUser`, and `csrfToken`; do not read superglobals in views.
6. **CSP:** Prefer same-origin assets. If an inline script is required, use the bootstrap nonce and follow [SECURITY.md](../../SECURITY.md).
7. **No business logic:** views display passed data only; database access and authorization belong in controllers/services/middleware.

## Do not

- Add Twig, Latte, Blade, or another template engine.
- Put secrets or env dumps in templates for “debugging” on shared environments.
- Place CSS under `app/views/` or put inline styles in templates.
