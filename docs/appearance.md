# Appearance and texts

## Styling

Everything is in `bitcoin-donations.css`. The variables and the root are in `:where()` (zero specificity), so you can set them anywhere. One base reset (a single class) gives every element inside the widget its own font, colour, background and border, so element rules of your site (`code`, `h2`, `p`, `a`, `button`) do not leak in; the widget's own rules are single-class too (`.bd-title`) and come after the reset, so they win over it by source order. To restyle a part, prefer the `--bd-*` properties below, or write a single-class rule on a documented class in a stylesheet loaded after `bitcoin-donations.css`, for example `.bd-title { font-size: 1.25rem; }`; no `!important` is needed. A site selector with more than one class (such as `.entry-content p`) can still outrank the widget, so use the class there too. Colours, radii, spacing and fonts are `--bd-*` custom properties with defaults; set them on `:root`, on `.bd-widget` or on any ancestor:

```css
:root { --bd-accent: #0b6bcb; --bd-accent-text: #fff; --bd-radius: 4px; --bd-max-width: 20rem; }
```

| variable | default | meaning |
|---|---|---|
| `--bd-accent`, `--bd-accent-text` | `#f7931a`, `#1d1300` | the Bitcoin symbol in the dialog header and the filled button (`data-bd-variant="solid"`) |
| `--bd-bg`, `--bd-text`, `--bd-muted` | `#fff`, `#1f2328`, `#667085` (dark: `#1c1f24`, `#eceef1`, `#9aa3b0`) | dialog surface, text, small labels |
| `--bd-row-bg`, `--bd-border`, `--bd-hover`, `--bd-qr-bg` | `#f4f5f7`, `#e2e5ea`, `#eceef1`, `#fff` (dark: `#272b32`, `#343a43`, `#30353d`) | details surface, lines, hover tone, QR card (the QR card stays white) |
| `--bd-radius`, `--bd-radius-small` | `16px`, `8px` (inner parts `10px`/`12px`) | dialog and inner corners (the button uses the small one) |
| `--bd-max-width`, `--bd-padding`, `--bd-gap` | none, `1.25rem`, `1rem` | maximum width of the dialog content (it normally grows with the QR code), padding, spacing |
| `--bd-font`, `--bd-mono`, `--bd-font-size` | `inherit`, monospace stack, `1rem` | fonts |
| `--bd-shadow`, `--bd-focus`, `--bd-toast-bg`, `--bd-toast-text` | see the CSS | shadow, focus ring, copy notice |

The page button is outlined and neutral: it takes the colour and font of the page (`--bd-border` sets its border). Add `data-bd-variant="solid"` to the script tag or the `<div class="bd-widget">` for a button filled with `--bd-accent`. The dialog follows `prefers-color-scheme`; force a theme with `data-bd-theme="light"` or `"dark"` on the widget or any ancestor (for example `<html data-bd-theme="dark">`). On a phone (touch screen) "Open in wallet" is the main button, with a mouse it is a quiet link.

Stable classes: `bd-widget` (the compact element), `bd-trigger` (the button) and `bd-trigger-label`, `bd-dialog` (the `<dialog>`) and `bd-dialog-body`, `bd-header`, `bd-mark`, `bd-title`, `bd-title-text`, `bd-description` (the payment description, one quiet line under the title; hide it with `.bd-description { display: none; }`), `bd-close`, `bd-views` and `bd-view` (the Lightning / On-chain tabs, shown only when both exist), `bd-views-sub` (the smaller LNURL / BOLT12 element under the Lightning tab, present whenever Lightning is offered; with only one of the two kinds it is a static label that also carries `bd-views-single`, with both it is a switch), `bd-views-single`, `bd-note` (its one-sentence explanation, only when both kinds exist), `bd-panel` (the content of one tab), `bd-qr-card`, `bd-qr`, `bd-rows`, `bd-row`, `bd-field`, `bd-address`, `bd-group` (a block of four characters), `bd-copy`, `bd-open`, `bd-toast`; the setup page also uses `bd-setup` and `bd-problem`. Structure outside these may change between versions.

## Texts and languages

The widget speaks the language of the nearest `lang` attribute (the element's own or the `html` element's): English, Czech, Slovak, German, French, Spanish, Portuguese, Italian, Dutch, Polish, Russian, Ukrainian, Turkish, Japanese, Chinese, Korean, Arabic, Persian, Indonesian and Vietnamese; anything else is English. Every Chinese tag (`zh`, `zh-TW`, `zh-Hant`, ...) currently gets the Simplified Chinese texts; Traditional Chinese is not translated yet. Arabic and Persian switch it to right-to-left. **Adding a language** is one block in the `TRANSLATIONS` table at the top of [`public/bitcoin-donations.js`](../public/bitcoin-donations.js); pull requests are welcome.

Every text can be overridden in `config.php` (`'texts' => [ 'title', 'donate', 'close', 'copy', 'copied', 'open', 'nohandler', 'bitcoin', 'lightning', 'lnurlnote', 'bolt12note' ]`, also used by the one-line embed) or with attributes on the element or the script tag; an attribute wins over `config.php`, which wins over the built-in texts: `data-bd-donate` (the button text), `data-bd-close`, `data-bd-title` (the dialog heading; the button text by default), `data-bd-lnurlnote` and `data-bd-bolt12note` (the one-sentence explanations of the LNURL / BOLT12 switch), `data-bd-copy`, `data-bd-copied`, `data-bd-open`, `data-bd-nohandler` (shown when "Open in wallet" seems to do nothing), `data-bd-label-bitcoin` (the name of the On-chain tab, "On-chain" by default; the key is still called `bitcoin`), `data-bd-label-lightning` (the name of the Lightning tab). To rename the tabs in `config.php`, set `'bitcoin' => '...'` for the On-chain tab and `'lightning' => '...'` for the Lightning tab.

Translations are machine-made; corrections are welcome.

If your site sends a Content-Security-Policy, see "Show it" in [Installation and configuration](installation.md#show-it).
