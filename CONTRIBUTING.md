# Contributing to Custom 404 Pro

Thanks for helping. Bugs and feature requests go to [GitHub issues](https://github.com/kunalnagar/custom-404-pro/issues). The WordPress.org support forum is not monitored.

- [Translations](#translations)
- [Code changes](#code-changes)

## Translations

The plugin has 92 strings, under the text domain `custom-404-pro`.

| Language | How it reaches sites |
|---|---|
| Japanese (`ja`) | Bundled in the plugin: `languages/custom-404-pro-ja.po` |
| Korean (`ko_KR`) | Bundled in the plugin: `languages/custom-404-pro-ko_KR.po` |
| Every other language | [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/custom-404-pro/), once one reaches 90% |

### Translate on translate.wordpress.org (recommended)

You only need a browser and a free WordPress.org account.

1. Log in at [login.wordpress.org](https://login.wordpress.org/).
2. Open the [Custom 404 Pro translation project](https://translate.wordpress.org/projects/wp-plugins/custom-404-pro/), pick your language, then **Stable (latest release)**.
3. Suggest translations for any strings.

A translation editor for your language reviews the suggestions. When a language reaches 90% approved, WordPress.org builds a language pack, and sites in that language download it automatically. No plugin release or pull request is needed. A language pack also replaces a translation bundled in the plugin.

Tips that get suggestions approved faster:

- Use the words WordPress itself uses in your language. Each locale has a glossary (`translate.wordpress.org/locale/<your-locale>/default/glossary/`) and usually a style guide; the [Polyglots handbook](https://make.wordpress.org/polyglots/handbook/) links to them.
- Keep placeholders exactly as they are: `%s`, `%d`, `%1$s`, `%2$d` and `%%`. Numbered ones may move within the sentence. Keep HTML tags such as `<b>…</b>` around the matching words.

### Report a wrong translation

Open a [translation issue](https://github.com/kunalnagar/custom-404-pro/issues/new?template=translation.yml). Say which language, which text is wrong, and what it should say. You don't need any tools.

### Send a translation as a pull request

Use this route to fix a bundled file (Japanese or Korean), or to bundle another language. You'll need [Poedit](https://poedit.net/), or GNU gettext (`brew install gettext` or `apt-get install gettext`).

**Start a new language**

Use the WordPress locale code, such as `de_DE`, `fr_FR`, `pt_BR` or `ja`. [translate.wordpress.org/locale](https://translate.wordpress.org/) lists them all.

- **Poedit:** choose **File > New from POT/PO file**, pick `languages/custom-404-pro.pot`, and choose the language. Save it as `languages/custom-404-pro-<locale>.po`. Poedit also writes the `.mo` next to it.
- **Command line:**

  ```bash
  msginit --no-translator --locale=de_DE \
    --input=languages/custom-404-pro.pot \
    --output=languages/custom-404-pro-de_DE.po
  ```

  Both routes set the `Language` and `Plural-Forms` headers the checks require. Copying the `.pot` by hand does not.

  A new language also needs an integration test that loads it in WordPress. Copy `tests/integration/KoreanTranslationTest.php` to `tests/integration/<Language>TranslationTest.php`, then change the locale, the file name and the expected strings to your translations. It runs in CI; you don't need WordPress or MySQL locally.

**Fix an existing translation**

Edit the `msgstr` lines in the `.po`.

**Then, either way:**

```bash
composer i18n:compile   # rebuild every languages/*.mo from its .po
composer test           # check the files
```

Commit both the `.po` and the `.mo`, then open a pull request. WordPress only reads the `.mo`, and the tests fail if it doesn't match the `.po`.

**What the checks enforce** (`tests/TranslationFilesTest.php`, plus the "Validate Translation Files" CI job):

- the file name's locale matches its `Language` header, and `Plural-Forms` is set;
- placeholders and HTML tags match the English exactly. A missing `%d` makes PHP throw an error when the string is shown;
- nothing is marked fuzzy ("Needs work" in Poedit). Fuzzy entries are left out of the `.mo`, so the string would silently stay in English;
- every entry still exists in `languages/custom-404-pro.pot`;
- the `.mo` holds exactly what the `.po` says;
- no `<script>`, `javascript:`, event handlers, `<iframe>` or `eval(` in any translation. A few strings are printed through `wp_kses_post()`.
- every bundled language has an integration test that switches to its locale and loads its `.mo` in WordPress.

Untranslated strings are allowed; they show in English.

### When the plugin's strings change (maintainers)

Regenerate the template, then merge it into every bundled translation:

```bash
composer makepot        # needs a running wp-env (npx wp-env start)
composer i18n:update    # new and changed strings arrive untranslated
composer i18n:compile
```

Without wp-env, any [WP-CLI](https://wp-cli.org/) install can regenerate the template from the plugin root:

```bash
wp i18n make-pot . languages/custom-404-pro.pot --domain=custom-404-pro --exclude=vendor,tests,node_modules
```

The `Project-Id-Version` in the `.pot` must match the plugin version (`tests/VersionTest.php`), so regenerate it for each release that changes strings.

## Code changes

```bash
composer install
composer lint                # PHPCS: WordPress standards, PHP 7.4 compatibility, text domain
composer test                # unit tests
```

The integration tests need MySQL and the WordPress test library:

```bash
bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
composer test:integration
```

CI runs them on every pull request, across the supported WordPress and PHP versions.

Keep each pull request to one change, with tests that fail without it. Use conventional commit subjects, such as `fix: …`, `feat: …` or `docs: …`.
