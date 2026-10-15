# Sadoje — Loco Translate workflow

## Purpose

Use this workflow whenever new translatable strings are added to the **Sadoje** WordPress child theme.

## 1. Update the translation template

1. In the WordPress admin, go to **Loco Translate → Temas → Sadoje**.
2. Click **Editar plantilla** (the link with the pencil icon).
3. This opens the translation template, **`sadoje.pot`**.
4. Click **Sync** to scan the theme for newly added translatable strings.
5. Click **Guardar** to save the updated template.

## 2. Translate the new strings into Spanish

1. Return to **Loco Translate → Temas → Sadoje**.
2. Click the **Spanish flag** to open the Spanish translation.
3. This opens **`sadoje-es_ES.po`** (the editable translation catalogue, not a `.pot` file).
4. The new strings from the updated template should now be available to translate.
5. If they do not appear, click **Sync** in the Spanish translation editor.
6. Enter the Spanish translations and click **Guardar**. Loco Translate should also update the compiled `.mo` file.

## Important: where to add new strings

- The **Add** button is available in the **`sadoje.pot` template editor**, not in the Spanish translation editor.
- **Do not add source strings directly to `sadoje-es_ES.po`** as a workaround. Strings that are not present in the template may be removed during a later synchronisation.
- Always add or discover new source strings in **`sadoje.pot` first**, save the template, and then sync the Spanish translation.
- For strings added to PHP code, prefer discovering them through **Sync** rather than adding them manually.

## Example PHP strings

```php
<?php esc_html_e( 'Don\'t have an account yet?', 'sadoje' ); ?>
<?php esc_html_e( 'Register here.', 'sadoje' ); ?>
```

Suggested translations:

| English | Spanish |
| --- | --- |
| Don't have an account yet? | ¿Todavía no tienes una cuenta? |
| Register here. | Regístrate aquí. |

## Quick checklist

- [ ] **Temas → Sadoje → Editar plantilla**
- [ ] **Sync** and **Guardar** `sadoje.pot`
- [ ] **Temas → Sadoje → Spanish flag**
- [ ] **Sync** the Spanish catalogue if needed
- [ ] Translate new strings and **Guardar**
- [ ] Check the translations on the website

> **File extension note:** `sadoje.pot` is the source translation template; `sadoje-es_ES.po` is the Spanish translation catalogue; `sadoje-es_ES.mo` is its compiled file used by WordPress.
