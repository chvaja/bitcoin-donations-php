/* Bitcoin donations widget.
   One-line embed:  <script src="/bitcoin-donations/bitcoin-donations.js" async></script>
   A compact "Donate with bitcoin" button appears where the script tag is; it opens a dialog with the QR code,
   the address and the wallet link. The stylesheet and the QR library are loaded from the folder of
   this script; the data comes from api.php in the same folder. Nothing is loaded from other domains.

   Advanced: an element <div class="bd-widget" data-bd-endpoint="..."> (or one rendered by the PHP widget() with
   data-bd-address, data-bd-uri, data-bd-qr, data-bd-lightning, data-bd-lnurl, data-bd-offer, data-bd-fixed, data-bd-description) is filled in the same way.
   Every text below can be overridden by the texts of config.php (delivered by api.php) or, with priority, by a
   data-bd-* attribute (data-bd-copy, data-bd-copied, data-bd-open, data-bd-nohandler, data-bd-donate, data-bd-close,
   data-bd-lnurlnote, data-bd-bolt12note, data-bd-title, data-bd-label-bitcoin, data-bd-label-lightning).
   data-bd-variant="solid" gives the button a filled look. Nothing here sets a style attribute (strict CSP friendly). */
( function () {
    'use strict';

    var script = document.currentScript; // only available while the script runs for the first time
    var base = script && script.src ? script.src.replace( /[?#].*$/, '' ).replace( /[^\/]*$/, '' ) : '';

    /* ---- Translations. To add a language, add one block here (key = BCP 47 language tag, any case). ---- */
    var TRANSLATIONS = {
        'en': { copy: 'Copy', copied: 'Copied', open: 'Open in wallet', nohandler: 'Nothing opened? Copy the address instead.', donate: 'Donate with bitcoin', close: 'Close', lnurlnote: 'Works with most Lightning wallets.', bolt12note: 'For newer wallets, for example Phoenix.' },
        'cs': { copy: 'Zkopírovat', copied: 'Zkopírováno', open: 'Otevřít v peněžence', nohandler: 'Nic se neotevřelo? Zkopírujte raději adresu.', donate: 'Přispět bitcoinem', close: 'Zavřít', lnurlnote: 'Funguje ve většině Lightning peněženek.', bolt12note: 'Pro novější peněženky, například Phoenix.' },
        'sk': { copy: 'Kopírovať', copied: 'Skopírované', open: 'Otvoriť v peňaženke', nohandler: 'Nič sa neotvorilo? Skopírujte radšej adresu.', donate: 'Prispieť bitcoinom', close: 'Zavrieť', lnurlnote: 'Funguje vo väčšine Lightning peňaženiek.', bolt12note: 'Pre novšie peňaženky, napríklad Phoenix.' },
        'de': { copy: 'Kopieren', copied: 'Kopiert', open: 'In Wallet öffnen', nohandler: 'Nichts geöffnet? Kopieren Sie stattdessen die Adresse.', donate: 'Mit Bitcoin spenden', close: 'Schließen', lnurlnote: 'Funktioniert mit den meisten Lightning-Wallets.', bolt12note: 'Für neuere Wallets, zum Beispiel Phoenix.' },
        'fr': { copy: 'Copier', copied: 'Copié', open: 'Ouvrir dans le portefeuille', nohandler: 'Rien ne s’est ouvert ? Copiez plutôt l’adresse.', donate: 'Faire un don en bitcoin', close: 'Fermer', lnurlnote: 'Fonctionne avec la plupart des portefeuilles Lightning.', bolt12note: 'Pour les portefeuilles récents, par exemple Phoenix.' },
        'es': { copy: 'Copiar', copied: 'Copiado', open: 'Abrir en la billetera', nohandler: '¿No se abrió nada? Copie la dirección.', donate: 'Donar con bitcoin', close: 'Cerrar', lnurlnote: 'Funciona con la mayoría de las billeteras Lightning.', bolt12note: 'Para billeteras recientes, por ejemplo Phoenix.' },
        'pt': { copy: 'Copiar', copied: 'Copiado', open: 'Abrir na carteira', nohandler: 'Nada abriu? Copie o endereço.', donate: 'Doar com bitcoin', close: 'Fechar', lnurlnote: 'Funciona com a maioria das carteiras Lightning.', bolt12note: 'Para carteiras mais recentes, por exemplo Phoenix.' },
        'it': { copy: 'Copia', copied: 'Copiato', open: 'Apri nel portafoglio', nohandler: 'Non si è aperto nulla? Copi l’indirizzo.', donate: 'Dona con bitcoin', close: 'Chiudi', lnurlnote: 'Funziona con la maggior parte dei portafogli Lightning.', bolt12note: 'Per i portafogli più recenti, ad esempio Phoenix.' },
        'nl': { copy: 'Kopiëren', copied: 'Gekopieerd', open: 'Openen in wallet', nohandler: 'Niets geopend? Kopieer het adres.', donate: 'Doneer met bitcoin', close: 'Sluiten', lnurlnote: 'Werkt met de meeste Lightning-wallets.', bolt12note: 'Voor nieuwere wallets, bijvoorbeeld Phoenix.' },
        'pl': { copy: 'Kopiuj', copied: 'Skopiowano', open: 'Otwórz w portfelu', nohandler: 'Nic się nie otworzyło? Proszę skopiować adres.', donate: 'Wesprzyj bitcoinem', close: 'Zamknij', lnurlnote: 'Działa w większości portfeli Lightning.', bolt12note: 'Dla nowszych portfeli, na przykład Phoenix.' },
        'ru': { copy: 'Копировать', copied: 'Скопировано', open: 'Открыть в кошельке', nohandler: 'Ничего не открылось? Скопируйте адрес.', donate: 'Пожертвовать биткоином', close: 'Закрыть', lnurlnote: 'Работает в большинстве Lightning-кошельков.', bolt12note: 'Для новых кошельков, например Phoenix.' },
        'uk': { copy: 'Копіювати', copied: 'Скопійовано', open: 'Відкрити в гаманці', nohandler: 'Нічого не відкрилося? Скопіюйте адресу.', donate: 'Пожертвувати біткоїном', close: 'Закрити', lnurlnote: 'Працює в більшості Lightning-гаманців.', bolt12note: 'Для новіших гаманців, наприклад Phoenix.' },
        'tr': { copy: 'Kopyala', copied: 'Kopyalandı', open: 'Cüzdanda aç', nohandler: 'Hiçbir şey açılmadı mı? Adresi kopyalayın.', donate: 'Bitcoin ile bağış yap', close: 'Kapat', lnurlnote: 'Çoğu Lightning cüzdanında çalışır.', bolt12note: 'Yeni cüzdanlar için, örneğin Phoenix.' },
        'ja': { copy: 'コピー', copied: 'コピーしました', open: 'ウォレットで開く', nohandler: '何も開きませんでしたか？アドレスをコピーしてください。', donate: 'ビットコインで寄付', close: '閉じる', lnurlnote: 'ほとんどの Lightning ウォレットで使えます。', bolt12note: '新しいウォレット向け（例：Phoenix）。' },
        'zh-Hans': { copy: '复制', copied: '已复制', open: '在钱包中打开', nohandler: '没有打开？请复制地址。', donate: '用比特币捐赠', close: '关闭', lnurlnote: '适用于大多数 Lightning 钱包。', bolt12note: '适用于较新的钱包，例如 Phoenix。' },
        'ko': { copy: '복사', copied: '복사됨', open: '지갑에서 열기', nohandler: '열리지 않나요? 주소를 복사하세요.', donate: '비트코인으로 후원하기', close: '닫기', lnurlnote: '대부분의 Lightning 지갑에서 작동합니다.', bolt12note: '최신 지갑용입니다(예: Phoenix).' },
        'ar': { copy: 'نسخ', copied: 'تم النسخ', open: 'فتح في المحفظة', nohandler: 'لم يُفتح شيء؟ انسخ العنوان بدلاً من ذلك.', donate: 'تبرع بالبيتكوين', close: 'إغلاق', lnurlnote: 'يعمل مع معظم محافظ Lightning.', bolt12note: 'للمحافظ الأحدث، مثل Phoenix.' },
        'fa': { copy: 'کپی', copied: 'کپی شد', open: 'باز کردن در کیف پول', nohandler: 'چیزی باز نشد؟ نشانی را کپی کنید.', donate: 'کمک مالی با بیت‌کوین', close: 'بستن', lnurlnote: 'با بیشتر کیف‌پول‌های Lightning کار می‌کند.', bolt12note: 'برای کیف‌پول‌های جدیدتر، مثلاً Phoenix.' },
        'id': { copy: 'Salin', copied: 'Tersalin', open: 'Buka di dompet', nohandler: 'Tidak ada yang terbuka? Salin alamatnya.', donate: 'Donasi dengan bitcoin', close: 'Tutup', lnurlnote: 'Berfungsi di sebagian besar dompet Lightning.', bolt12note: 'Untuk dompet yang lebih baru, misalnya Phoenix.' },
        'vi': { copy: 'Sao chép', copied: 'Đã sao chép', open: 'Mở trong ví', nohandler: 'Không có gì mở ra? Hãy sao chép địa chỉ.', donate: 'Ủng hộ bằng bitcoin', close: 'Đóng', lnurlnote: 'Hoạt động với hầu hết ví Lightning.', bolt12note: 'Dành cho các ví mới hơn, ví dụ Phoenix.' }
    };
    var RTL = { ar: true, fa: true };
    var LABELS = { bitcoin: 'On-chain', lightning: 'Lightning' };

    var ICON_COPY = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6.5A2.5 2.5 0 0 1 7.5 4H15"/></svg>';
    var ICON_CHECK = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
    var ICON_OPEN = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17L17 7M8 7h9v9"/></svg>';

    var ICON_BITCOIN = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 5h5.2a3 3 0 0 1 0 6H8m0 0h6a3.2 3.2 0 0 1 0 6.4H8M8 5v12.4M10.5 2.5V5m3 0V2.5m-3 14.9v3.1m3-3.1v3.1"/></svg>';
    var ICON_LIGHTNING = '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M13.5 2 5 13.5h5.8L9.5 22 19 10h-5.9z"/></svg>';
    var ICON_CLOSE = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';

    var ALNUM = /^[0-9A-Z $%*+\-.\/:]*$/;

    /* ---- Language ---- */

    /** Tag of the nearest non-empty lang attribute (own element or an ancestor, the html element included), or ''. */
    function nearestLang( box ) {
        var holder = box.closest ? box.closest( '[lang]:not([lang=""])' ) : null;
        return holder ? String( holder.getAttribute( 'lang' ) ) : '';
    }

    /** Matches the full tag, then the base language; any zh-* maps to zh-Hans. Returns a TRANSLATIONS key. */
    function pickLanguage( tag ) {
        var wanted = tag.toLowerCase().replace( /_/g, '-' );
        var base = wanted.split( '-' )[ 0 ];
        if ( base === 'zh' ) {
            return 'zh-Hans';
        }
        if ( base === 'in' ) {
            base = 'id'; // legacy code of Indonesian
        }
        var keys = Object.keys( TRANSLATIONS );
        for ( var i = 0; i < keys.length; i++ ) {
            if ( keys[ i ].toLowerCase() === wanted ) {
                return keys[ i ];
            }
        }
        for ( var j = 0; j < keys.length; j++ ) {
            if ( keys[ j ].toLowerCase() === base ) {
                return keys[ j ];
            }
        }
        return 'en';
    }

    /** Priority per text: data-bd-* attribute, then the texts of the configuration (api.php), then the built-in table. */
    function textsFor( box, configured ) {
        var language = pickLanguage( nearestLang( box ) );
        var table = TRANSLATIONS[ language ];
        var set = configured || {};
        var out = { language: language };
        [ 'copy', 'copied', 'open', 'nohandler', 'donate', 'close', 'lnurlnote', 'bolt12note' ].forEach( function ( key ) {
            out[ key ] = box.getAttribute( 'data-bd-' + key ) || set[ key ] || table[ key ];
        } );
        out.title = box.getAttribute( 'data-bd-title' ) || set.title || '';
        out.bitcoin = box.getAttribute( 'data-bd-label-bitcoin' ) || set.bitcoin || LABELS.bitcoin;
        out.lightning = box.getAttribute( 'data-bd-label-lightning' ) || set.lightning || LABELS.lightning;
        return out;
    }

    /* ---- QR code ---- */

    /** Splits the payload into runs that are either all QR-alphanumeric (dense) or plain bytes. */
    function segments( payload ) {
        var out = [];
        payload.split( /([?&=])/ ).forEach( function ( part ) {
            if ( part === '' ) {
                return;
            }
            var mode = part.length >= 10 && ALNUM.test( part ) ? 'Alphanumeric' : 'Byte';
            var last = out[ out.length - 1 ];
            if ( last && last.mode === mode ) {
                last.text += part;
            } else {
                out.push( { mode: mode, text: part } );
            }
        } );
        return out;
    }

    /* Smallest on-screen size of one QR module in CSS pixels. Phone cameras read a screen from arm's length, and at
       3 px (6 or more device pixels on today's phones) neighbouring modules stay separate even for a dense code. The
       dialog grows to give the code this much room; only on a screen narrower than the code does it shrink. */
    var MIN_MODULE_PX = 3;
    var QUIET_MODULES = 4;

    /**
     * Draws the payload (error correction M: a screen has no dirt or scratches, and the next level would add about a
     * quarter more modules; the largest QR version 40 holds 3391 alphanumeric characters at M). Returns null only when
     * the data physically does not fit, else { svg, size } where size is the width in CSS pixels for MIN_MODULE_PX.
     */
    function drawQr( payload ) {
        try {
            var qr = qrcode( 0, 'M' );
            segments( payload ).forEach( function ( segment ) {
                qr.addData( segment.text, segment.mode );
            } );
            qr.make();
            return {
                svg: qr.createSvgTag( { scalable: true, cellSize: 2, margin: QUIET_MODULES * 2 } ),
                size: ( qr.getModuleCount() + 2 * QUIET_MODULES ) * MIN_MODULE_PX
            };
        } catch ( e ) {
            return null; // the library throws "code length overflow" beyond version 40
        }
    }

    /**
     * The views that exist for the data, in tab order: 'lnurl' and 'bolt12' (the two Lightning codes, each only when
     * configured) and 'bitcoin' (the on-chain address). Lightning comes first, so it is the default view.
     */
    function views( d ) {
        var out = [];
        if ( d.lnurl && d.lightning ) {
            out.push( 'lnurl' );
        }
        if ( d.offer ) {
            out.push( 'bolt12' );
        }
        if ( d.address && d.uri && d.qr ) {
            out.push( 'bitcoin' );
        }
        return out;
    }

    function defaultView( d ) {
        return views( d )[ 0 ] || '';
    }

    /**
     * The code to show for a view. Returns { svg, size, view, copy } or null (an unknown view, or data that does not
     * physically fit one QR code); copy is the text that a click on the code copies: the LNURL, the offer or the address.
     * LNURL is drawn as LIGHTNING:LNURL1... and an offer as the bare offer, both in upper case for the dense
     * alphanumeric QR mode; the on-chain code is the plain bitcoin: request.
     */
    function pickQr( d, view ) {
        if ( typeof qrcode !== 'function' ) {
            return null;
        }
        var shown = {
            lnurl: d.lnurl ? { payload: 'LIGHTNING:' + d.lnurl.toUpperCase(), copy: d.lnurl } : null,
            bolt12: d.offer ? { payload: d.offer.toUpperCase(), copy: d.offer } : null,
            bitcoin: d.qr ? { payload: d.qr, copy: d.address } : null
        }[ view ];
        var drawn = shown ? drawQr( shown.payload ) : null;
        return drawn && { svg: drawn.svg, size: drawn.size, view: view, copy: shown.copy };
    }

    /**
     * What the details under the code show for a view ('lnurl', 'bolt12' or 'bitcoin'): one row (kind 'address' for the
     * Lightning address, 'offer' or 'bitcoin'; value is the full text that its copy button copies) and the link of "Open
     * in wallet".
     */
    function viewDetails( d, view ) {
        if ( view === 'lnurl' ) {
            return { rows: [ { kind: 'address', value: d.lightning } ], link: 'lightning:' + d.lnurl.toUpperCase() };
        }
        if ( view === 'bolt12' ) {
            return { rows: [ { kind: 'offer', value: d.offer } ], link: 'lightning:' + d.offer };
        }
        return { rows: [ { kind: 'bitcoin', value: d.address } ], link: d.uri };
    }

    /** A long value (a BOLT12 offer runs to hundreds of characters) as its beginning and end. */
    function shorten( value ) {
        return value.length > 28 ? value.slice( 0, 16 ) + '\u2026' + value.slice( -8 ) : value;
    }

    var dialogCount = 0;
    var loading = {};

    /** Runs the callback once the file is loaded or failed (an element made by this script is loaded only once). */
    function whenLoaded( key, create, callback ) {
        if ( ! loading[ key ] ) {
            loading[ key ] = { waiting: [], finished: false };
            var node = create();
            var done = function () {
                node.setAttribute( 'data-bd-settled', '' ); // lets another instance of this script see the outcome
                var entry = loading[ key ];
                entry.finished = true;
                entry.waiting.splice( 0 ).forEach( function ( fn ) { fn(); } );
            };
            node.onload = done;
            node.onerror = done;
            document.head.appendChild( node );
        }
        if ( loading[ key ].finished ) {
            callback();
        } else {
            loading[ key ].waiting.push( callback );
        }
    }

    /** Runs the callback once the QR library exists (loading it from this script's folder when needed). */
    function withQr( callback ) {
        if ( typeof qrcode === 'function' || ! base ) {
            callback();
            return;
        }
        whenLoaded( 'qr', function () {
            var tag = document.createElement( 'script' );
            tag.src = base + 'vendor/qrcode.js';
            return tag;
        }, callback );
    }

    /** Runs the callback once the stylesheet is there, so the card never appears unstyled. */
    function withStylesheet( callback ) {
        var existing = base && ! loading.css ? document.querySelector( 'link[href*="bitcoin-donations.css"]' ) : null;
        if ( ! base || ( existing && ( existing.sheet || existing.hasAttribute( 'data-bd-settled' ) ) ) ) {
            callback(); // loaded, or already failed: the card then appears unstyled, like for the first instance
            return;
        }
        if ( existing ) {
            // Another instance of this script (or the page) added the link and it is still loading. The timer covers
            // a link whose outcome was missed, so the card is never held back for good.
            var once = function () {
                if ( once.called ) {
                    return;
                }
                once.called = true;
                callback();
            };
            existing.addEventListener( 'load', once );
            existing.addEventListener( 'error', once );
            setTimeout( once, 5000 );
            return;
        }
        whenLoaded( 'css', function () {
            var link = document.createElement( 'link' );
            link.rel = 'stylesheet';
            link.href = base + 'bitcoin-donations.css';
            return link;
        }, callback );
    }

    /* ---- Clipboard ---- */

    /**
     * The old way (a hidden textarea and execCommand); true only when the text was really selected and the browser
     * reports success. The field goes inside the open dialog: everything outside a modal dialog is inert, so a field in
     * the body cannot be selected and execCommand would copy whatever was selected before.
     */
    function copyWithTextarea( text, host ) {
        var previous = document.activeElement;
        var area = document.createElement( 'textarea' );
        area.value = text;
        area.setAttribute( 'readonly', '' );
        area.className = 'bd-clipboard';
        ( host || document.body ).appendChild( area );
        area.select();
        area.setSelectionRange( 0, text.length ); // iOS ignores select()
        var ok = false;
        try {
            ok = area.selectionStart !== area.selectionEnd && document.execCommand( 'copy' );
        } catch ( e ) {
            ok = false;
        }
        area.parentNode.removeChild( area );
        if ( previous && previous.focus ) {
            previous.focus();
        }
        return ok;
    }

    /** Resolves when the text was copied (host: the open dialog, see copyWithTextarea); rejects when neither the clipboard API nor the old way worked. */
    function copyText( text, host ) {
        var fallback = function () {
            return copyWithTextarea( text, host ) ? Promise.resolve() : Promise.reject( new Error( 'copy failed' ) );
        };
        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            return navigator.clipboard.writeText( text ).catch( fallback );
        }
        return fallback();
    }

    /** When copying is impossible, the text is selected so that the visitor can copy it by hand. */
    function selectContents( node ) {
        var selection = window.getSelection ? window.getSelection() : null;
        if ( ! node || ! selection || ! document.createRange ) {
            return;
        }
        var range = document.createRange();
        range.selectNodeContents( node );
        selection.removeAllRanges();
        selection.addRange( range );
    }

    /**
     * The short notice below the card and the check mark on a button. Returns a function( message, button, iconOnButton );
     * a button that still shows the check mark from an earlier copy is reset first.
     */
    function noticeFeedback( toast ) {
        var timer = null;
        var marked = null;
        var reset = function () {
            if ( marked ) {
                marked.innerHTML = ICON_COPY;
                marked = null;
            }
        };
        return function ( message, button, iconOnButton ) {
            reset();
            toast.textContent = message;
            toast.setAttribute( 'data-bd-visible', '1' );
            if ( iconOnButton ) {
                button.innerHTML = ICON_CHECK;
                marked = button;
            }
            clearTimeout( timer );
            timer = setTimeout( function () {
                toast.removeAttribute( 'data-bd-visible' );
                toast.textContent = '';
                reset();
            }, 1500 );
        };
    }

    /* ---- Card ---- */

    function el( tag, className, parent ) {
        var node = document.createElement( tag );
        if ( className ) {
            node.className = className;
        }
        if ( parent ) {
            parent.appendChild( node );
        }
        return node;
    }

    /** The address in blocks of four characters; the gaps are only visual, the text has no spaces. */
    function groupedAddress( address, parent ) {
        var code = el( 'code', 'bd-address', parent );
        code.setAttribute( 'dir', 'ltr' );
        for ( var i = 0; i < address.length; i += 4 ) {
            el( 'span', 'bd-group', code ).textContent = address.slice( i, i + 4 );
        }
        return code;
    }

    /**
     * One line of the card: the value (a long one shortened) with its own copy button, which copies the full value.
     * Returns the element with the text, so that it can be selected when copying fails.
     */
    function row( card, label, value, kind, copyLabel, onCopy ) { // label names the value for the screen reader only
        var line = el( 'div', 'bd-row', card );
        var field = el( 'div', 'bd-field', line );
        var code;
        if ( kind === 'bitcoin' ) {
            code = groupedAddress( value, field );
        } else {
            code = el( 'code', 'bd-address', field );
            code.setAttribute( 'dir', 'ltr' );
            code.textContent = shorten( value );
        }
        var button = el( 'button', 'bd-copy', line );
        button.type = 'button';
        button.setAttribute( 'aria-label', copyLabel + ': ' + label );
        button.innerHTML = ICON_COPY;
        button.addEventListener( 'click', function () {
            onCopy( value, button, code, function () { code.textContent = value; } ); // on failure the whole value is shown and selected
        } );
        return code;
    }

    /** "Open in wallet": when nothing seems to have happened (no wallet handles bitcoin: links), suggests copying. */
    function openLink( card, t, announce ) {
        var open = el( 'a', 'bd-open', card );
        open.appendChild( document.createTextNode( t.open ) );
        open.insertAdjacentHTML( 'beforeend', ICON_OPEN );
        open.addEventListener( 'click', function () {
            var left = false;
            var leave = function () { left = true; };
            window.addEventListener( 'blur', leave );
            document.addEventListener( 'visibilitychange', leave );
            setTimeout( function () {
                window.removeEventListener( 'blur', leave );
                document.removeEventListener( 'visibilitychange', leave );
                if ( ! left && document.visibilityState === 'visible' ) {
                    announce( t.nohandler, null, false );
                }
            }, 1500 );
        } );
        return open;
    }

    /** The compact element on the page: one outlined button with the Bitcoin symbol (filled with data-bd-variant="solid"). */
    function triggerButton( box, label ) {
        var trigger = el( 'button', 'bd-trigger', box );
        trigger.type = 'button';
        trigger.setAttribute( 'aria-haspopup', 'dialog' );
        trigger.insertAdjacentHTML( 'beforeend', ICON_BITCOIN );
        el( 'span', 'bd-trigger-label', trigger ).textContent = label;
        return trigger;
    }

    /**
     * A switch of equal segments (a radio group with roving focus and arrow keys). items: [ { value, label } ];
     * onPick( value ) is called when the visitor picks one. Returns { group, mark( value ) }; mark() only shows the
     * state and does not call onPick.
     */
    function segmented( parent, extraClass, ariaLabel, items, onPick ) {
        var group = el( 'div', 'bd-views' + ( extraClass ? ' ' + extraClass : '' ), parent );
        group.setAttribute( 'role', 'radiogroup' );
        group.setAttribute( 'aria-label', ariaLabel );
        var buttons = items.map( function ( item ) {
            var button = el( 'button', 'bd-view', group );
            button.type = 'button';
            button.setAttribute( 'role', 'radio' );
            button.textContent = item.label;
            return button;
        } );
        var mark = function ( index ) {
            buttons.forEach( function ( button, i ) {
                button.setAttribute( 'aria-checked', i === index ? 'true' : 'false' );
                button.tabIndex = i === index ? 0 : -1;
            } );
        };
        var pick = function ( index, focus ) {
            mark( index );
            if ( focus ) {
                buttons[ index ].focus();
            }
            onPick( items[ index ].value );
        };
        buttons.forEach( function ( button, index ) {
            button.addEventListener( 'click', function () { pick( index, false ); } );
            button.addEventListener( 'keydown', function ( event ) {
                var rtl = group.closest( '[dir="rtl"]' ) !== null;
                var step = { ArrowRight: rtl ? -1 : 1, ArrowDown: 1, ArrowLeft: rtl ? 1 : -1, ArrowUp: -1 }[ event.key ];
                if ( step ) {
                    event.preventDefault();
                    pick( ( index + step + buttons.length ) % buttons.length, true );
                }
            } );
        } );
        mark( 0 );
        return {
            group: group,
            mark: function ( value ) {
                mark( items.map( function ( item ) { return item.value; } ).indexOf( value ) );
            }
        };
    }

    /** The modal dialog: opens and closes natively where <dialog> exists, with a plain fallback elsewhere. */
    function dialogControls( dialog, trigger ) {
        var modal = typeof dialog.showModal === 'function';
        var pressedOnBackdrop = false;
        var close = function () {
            if ( modal ) {
                dialog.close();
            } else {
                dialog.removeAttribute( 'open' );
                trigger.focus();
            }
        };
        trigger.addEventListener( 'click', function () {
            if ( modal ) {
                dialog.showModal();
            } else {
                dialog.setAttribute( 'open', '' );
            }
        } );
        // A click on the backdrop lands on the dialog element itself (its body fills the rest); a drag that starts
        // inside, for example while selecting text, must not close it.
        dialog.addEventListener( 'mousedown', function ( event ) { pressedOnBackdrop = event.target === dialog; } );
        dialog.addEventListener( 'click', function ( event ) {
            if ( event.target === dialog && pressedOnBackdrop ) {
                close();
            }
        } );
        dialog.addEventListener( 'keydown', function ( event ) {
            if ( ! modal && event.key === 'Escape' ) {
                close();
            }
        } );
        if ( modal ) {
            dialog.addEventListener( 'close', function () { trigger.focus(); } ); // also after Esc
        }
        return close;
    }

    function render( box, d ) {
        var t = textsFor( box, d.texts );
        var kinds = views( d );
        var hasLightning = kinds.indexOf( 'lnurl' ) >= 0 || kinds.indexOf( 'bolt12' ) >= 0;
        var hasBitcoin = kinds.indexOf( 'bitcoin' ) >= 0;
        box.textContent = '';
        var trigger = triggerButton( box, t.donate );

        var dialog = el( 'dialog', 'bd-dialog', box );
        dialog.setAttribute( 'aria-modal', 'true' );
        var body = el( 'div', 'bd-dialog-body', dialog );
        var header = el( 'div', 'bd-header', body );
        var heading = el( 'h2', 'bd-title', header );
        heading.id = 'bd-title-' + ( ++dialogCount );
        el( 'span', 'bd-mark', heading ).innerHTML = ICON_BITCOIN;
        el( 'span', 'bd-title-text', heading ).textContent = t.title || t.donate;
        dialog.setAttribute( 'aria-labelledby', heading.id );
        if ( d.description ) {
            el( 'p', 'bd-description', header ).textContent = d.description; // the owner's payment description, exactly as set
        }
        var closeButton = el( 'button', 'bd-close', header );
        closeButton.type = 'button';
        closeButton.setAttribute( 'aria-label', t.close );
        closeButton.innerHTML = ICON_CLOSE;
        closeButton.addEventListener( 'click', dialogControls( dialog, trigger ) );

        var toast = el( 'div', 'bd-toast', body );
        toast.setAttribute( 'role', 'status' );
        toast.setAttribute( 'aria-live', 'polite' );
        var announce = noticeFeedback( toast );

        // Copies the text; on failure the visible text is selected and its row is marked, nothing is announced.
        function copy( text, button, iconOnButton, shown, expand ) {
            copyText( text, dialog ).then( function () {
                announce( t.copied, button, iconOnButton );
            }, function () {
                if ( expand ) {
                    expand();
                }
                selectContents( shown );
                var line = shown && shown.closest ? shown.closest( '.bd-row' ) : null;
                if ( line ) {
                    line.setAttribute( 'data-bd-failed', '' );
                    setTimeout( function () { line.removeAttribute( 'data-bd-failed' ); }, 3000 );
                }
            } );
        }

        var panel = el( 'div', 'bd-panel', body ); // the part that follows the tab; centred in the locked size of the dialog
        var qrCard = el( 'div', 'bd-qr-card', panel );
        var qrButton = el( 'button', 'bd-qr', qrCard );
        qrButton.type = 'button';
        var current = null;
        var codes = {}; // full value => its element on the card
        // Every code is shown in the box of the largest one (less dense codes just get bigger modules).
        var qrSize = Math.max.apply( null, kinds.map( function ( view ) { var one = pickQr( d, view ); return one ? one.size : 0; } ) );

        /** The name of a view for the screen reader: On-chain, or Lightning with the kind of code. */
        function viewLabel( view ) {
            return view === 'bitcoin' ? t.bitcoin : t.lightning + ' \u00b7 ' + ( view === 'lnurl' ? 'LNURL' : 'BOLT12' );
        }

        function showQr( view ) {
            current = pickQr( d, view );
            qrCard.hidden = ! current;
            if ( ! current ) {
                return;
            }
            var label = viewLabel( current.view );
            qrButton.setAttribute( 'aria-label', t.copy + ': ' + label );
            qrButton.innerHTML = current.svg;
            var image = qrButton.querySelector( 'svg' );
            if ( image ) {
                image.setAttribute( 'role', 'img' );
                image.setAttribute( 'aria-label', 'QR ' + label );
                image.setAttribute( 'width', String( qrSize ) ); // an attribute, not a style: strict CSP friendly
            }
        }
        qrButton.addEventListener( 'click', function () {
            if ( current ) {
                copy( current.copy, qrButton, false, codes[ current.copy ] || null );
            }
        } );

        var rows = el( 'div', 'bd-rows', panel );
        var onCopy = function ( text, button, code, expand ) { copy( text, button, true, code, expand ); };
        var open = openLink( panel, t, announce );

        // The details follow the chosen view: each row copies its own full value, the link opens what is shown.
        function showView( view ) {
            var details = viewDetails( d, view );
            rows.textContent = '';
            codes = {};
            details.rows.forEach( function ( item ) {
                codes[ item.value ] = row( rows, item.kind === 'bitcoin' ? t.bitcoin : t.lightning + ( item.kind === 'offer' ? ' \u00b7 BOLT12' : '' ), item.value, item.kind, t.copy, onCopy );
            } );
            open.href = details.link;
            showQr( view );
        }

        // Lightning (default) and On-chain are the two main tabs; under Lightning a small switch picks LNURL or BOLT12.
        // The Lightning kind switch is always shown, so the visitor sees which kind the code is; with only one kind it
        // has just that one (selected) segment, and the one-sentence note (which explains the choice) is left out.
        var sub = kinds.indexOf( 'lnurl' ) >= 0 ? 'lnurl' : 'bolt12';
        var bothKinds = kinds.indexOf( 'lnurl' ) >= 0 && kinds.indexOf( 'bolt12' ) >= 0;
        var tabs = hasLightning && hasBitcoin
            ? segmented( body, '', t.lightning + ' / ' + t.bitcoin, [ { value: 'lightning', label: t.lightning }, { value: 'bitcoin', label: t.bitcoin } ], function ( value ) { select( value === 'bitcoin' ? 'bitcoin' : sub ); } )
            : null;
        var subItems = [ { value: 'lnurl', label: 'LNURL' }, { value: 'bolt12', label: 'BOLT12' } ].filter( function ( item ) {
            return kinds.indexOf( item.value ) >= 0;
        } );
        var subs = hasLightning
            ? segmented( body, 'bd-views-sub' + ( bothKinds ? '' : ' bd-views-single' ), 'LNURL / BOLT12', subItems, function ( value ) { select( value ); } )
            : null;
        var note = bothKinds ? el( 'p', 'bd-note', body ) : null;
        [ tabs && tabs.group, subs && subs.group, note ].forEach( function ( node ) {
            if ( node ) {
                body.insertBefore( node, panel );
            }
        } );

        function select( view ) {
            if ( view !== 'bitcoin' ) {
                sub = view;
            }
            if ( tabs ) {
                tabs.mark( view === 'bitcoin' ? 'bitcoin' : 'lightning' );
            }
            if ( subs ) {
                subs.group.hidden = view === 'bitcoin';
                subs.mark( sub );
            }
            if ( note ) {
                note.hidden = view === 'bitcoin';
                note.textContent = sub === 'lnurl' ? t.lnurlnote : t.bolt12note;
            }
            showView( view );
        }
        select( defaultView( d ) );

        // The dialog keeps the size of its largest tab: at the first opening each view is laid out once and the
        // maximum is locked (CSSOM, not a style attribute: strict CSP friendly); then the default view is shown again.
        if ( kinds.length > 1 ) {
            trigger.addEventListener( 'click', function () {
                var width = 0, height = 0;
                kinds.forEach( function ( view ) {
                    select( view );
                    width = Math.max( width, body.offsetWidth );
                    height = Math.max( height, body.offsetHeight );
                } );
                select( defaultView( d ) );
                body.style.minInlineSize = width + 'px';
                body.style.minBlockSize = height + 'px';
            }, { once: true } );
        }

        if ( RTL[ t.language ] ) {
            box.setAttribute( 'dir', 'rtl' );
        }
    }

    /* ---- Data ---- */

    function isBitcoinUri( value ) {
        return typeof value === 'string' && value.indexOf( 'bitcoin:' ) === 0;
    }

    /** The string values of a JSON object (the texts of the configuration); anything else is ignored. */
    function stringValues( object ) {
        var out = {};
        if ( object && typeof object === 'object' ) {
            Object.keys( object ).forEach( function ( key ) {
                if ( typeof object[ key ] === 'string' ) {
                    out[ key ] = object[ key ];
                }
            } );
        }
        return out;
    }

    /** What the card needs from plain values (a text per key, '' when absent); null when there is nothing to show. */
    function fromValues( v, texts ) {
        var onchain = isBitcoinUri( v.uri ) && v.address && v.qr;
        var d = {
            address: onchain ? v.address : '', uri: onchain ? v.uri : '', qr: onchain ? v.qr : '',
            lightning: v.lightning || '', lnurl: v.lnurl || '', offer: v.offer || '', fixed: !! v.fixed, description: v.description || '', texts: texts
        };
        return views( d ).length ? d : null;
    }

    /** JSON of the endpoint to what the card needs. */
    function fromJson( data ) {
        if ( ! data || data.status !== 'ok' ) {
            return null;
        }
        var text = function ( key ) { return typeof data[ key ] === 'string' ? data[ key ] : ''; };
        return fromValues( {
            address: text( 'address' ), uri: text( 'uri' ), qr: text( 'qr' ), lightning: text( 'lightning' ),
            lnurl: text( 'lnurl' ), offer: text( 'offer' ), fixed: data.fixed === true, description: text( 'description' )
        }, stringValues( data.texts ) );
    }

    function fromAttributes( box ) {
        var text = function ( key ) { return box.getAttribute( 'data-bd-' + key ) || ''; };
        return fromValues( {
            address: text( 'address' ), uri: text( 'uri' ), qr: text( 'qr' ), lightning: text( 'lightning' ),
            lnurl: text( 'lnurl' ), offer: text( 'offer' ), fixed: text( 'fixed' ) === '1', description: text( 'description' )
        }, {} );
    }

    /** Fills one element. Whatever goes wrong, the element is left as it was; done( success ) is optional. */
    function mount( box, done ) {
        if ( box.getAttribute( 'data-bd-ready' ) ) {
            return;
        }
        box.setAttribute( 'data-bd-ready', '1' );
        var report = typeof done === 'function' ? done : function () {};
        withStylesheet( function () {} ); // starts loading at once; the card waits for it below
        var finish = function ( d ) {
            if ( ! d ) {
                report( false );
                return;
            }
            withStylesheet( function () {
                withQr( function () {
                    render( box, d );
                    report( true );
                } );
            } );
        };
        var endpoint = box.getAttribute( 'data-bd-endpoint' );
        if ( ! endpoint ) {
            finish( fromAttributes( box ) );
            return;
        }
        if ( typeof fetch !== 'function' ) {
            finish( null );
            return;
        }
        fetch( endpoint, { cache: 'no-store', credentials: 'omit' } )
            .then( function ( response ) { return response.json(); } )
            .then( function ( data ) { finish( fromJson( data ) ); } )
            .catch( function () { finish( null ); } );
    }

    window.BitcoinDonations = { mount: mount, pickQr: pickQr, viewDetails: viewDetails, views: views, defaultView: defaultView }; // all but mount are internal (used by the test suite)

    /* ---- Start ---- */

    /** Puts the box where the script tag is (at the top of the body for a script in the head); false when too early. */
    function place( box, tag ) {
        var parent = tag.parentNode;
        if ( parent && parent !== document.head ) {
            parent.insertBefore( box, tag );
            return true;
        }
        if ( document.body ) {
            document.body.insertBefore( box, document.body.firstChild );
            return true;
        }
        return false;
    }

    /** The one-line embed: an empty card (invisible until filled) is created at the script tag. */
    function embedAtScript( tag ) {
        var box = document.createElement( 'div' );
        box.className = 'bd-widget';
        box.setAttribute( 'data-bd-auto', '1' );
        box.setAttribute( 'data-bd-endpoint', base + 'api.php' );
        for ( var i = 0; i < tag.attributes.length; i++ ) {
            if ( tag.attributes[ i ].name.indexOf( 'data-bd-' ) === 0 ) {
                box.setAttribute( tag.attributes[ i ].name, tag.attributes[ i ].value );
            }
        }
        if ( tag.getAttribute( 'lang' ) ) {
            box.setAttribute( 'lang', tag.getAttribute( 'lang' ) );
        }
        var fill = function () {
            mount( box, function ( success ) {
                if ( ! success && box.parentNode ) {
                    box.parentNode.removeChild( box );
                }
            } );
        };
        if ( place( box, tag ) ) {
            fill();
        } else {
            document.addEventListener( 'DOMContentLoaded', function () {
                if ( place( box, tag ) ) {
                    fill();
                }
            } );
        }
    }

    function start() {
        var boxes = document.querySelectorAll( '.bd-widget' );
        for ( var i = 0; i < boxes.length; i++ ) {
            mount( boxes[ i ] );
        }
    }

    // A page that already has its own elements when the script runs gets no extra card. Elements parsed later are
    // still filled in once the document is complete (the data-bd-ready mark prevents a second fill).
    var hasManualWidgets = !! document.querySelector( '.bd-widget:not([data-bd-auto])' );
    var embedded = !! ( script && base && ! hasManualWidgets );
    if ( embedded ) {
        embedAtScript( script );
    }
    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', start );
    } else if ( ! embedded ) {
        start();
    }
}() );
