/**
 * ショートコード画面の委譲イベント処理
 *
 * 以前は HTML に直接書いていたイベント属性（onclick など）を、data-* 属性に置き換えたもの。
 * wp.org ガイドライン対応：インラインのイベント属性は使わず、ここで 1 か所だけ
 * ドキュメントにリスナーを付ける。data-ktp-action の値は下の switch に並べたものだけを実行し、
 * 属性の文字列から任意の関数名を呼ぶことはしない。
 */
(function () {
    'use strict';

    var INNER_INTERACTIVE = 'input, select, button, a, form, label';

    /** el から上へたどり、test が真になる最初の要素を返す。 */
    function up(el, test) {
        while (el && el.nodeType === 1) {
            if (test(el)) {
                return el;
            }
            el = el.parentNode;
        }
        return null;
    }

    function hasAttr(name) {
        return function (el) {
            return el.hasAttribute(name);
        };
    }

    function matchesSel(el, sel) {
        var fn = el.matches || el.msMatchesSelector || el.webkitMatchesSelector;
        return fn ? fn.call(el, sel) : false;
    }

    function insideInteractive(target, boundary) {
        return !!up(target, function (el) {
            return el !== boundary && matchesSel(el, INNER_INTERACTIVE);
        });
    }

    /** 同一オリジンの URL だけ遷移させる（URL を扱えない古い環境では従来どおり遷移）。 */
    function navigate(url) {
        if (!url) {
            return;
        }
        try {
            if (new URL(url, window.location.href).origin !== window.location.origin) {
                return;
            }
        } catch (e) {
            if (typeof URL === 'function') {
                return;
            }
        }
        window.location.href = url;
    }

    /** 一覧の行クリック：Cookie 保存、モバイルでは詳細へスクロールするためのハッシュ付与。 */
    function navigateRow(row) {
        var url = row.getAttribute('data-href');
        var cookieName = row.getAttribute('data-cookie-name');
        if (!url) {
            return;
        }
        if (cookieName) {
            document.cookie = cookieName + '=' + row.getAttribute('data-cookie-id');
        }
        if (window.matchMedia && window.matchMedia('(max-width:767px)').matches) {
            var hash = 'ktp-detail';
            try {
                window.sessionStorage.setItem('ktpwp_scroll_to_detail', '1');
            } catch (e) { /* 保存できなくても遷移は続ける */ }
            try {
                var tab = new URL(url, window.location.href).searchParams.get('tab_name');
                if (tab) {
                    hash = 'ktp-detail-' + tab;
                }
            } catch (e2) { /* URL が解釈できなければ既定のハッシュ */ }
            url = url + (url.indexOf('#') !== -1 ? '' : '#' + hash);
        }
        navigate(url);
    }

    function submitForm(form) {
        if (form && form.tagName === 'FORM') {
            HTMLFormElement.prototype.submit.call(form);
        }
    }

    function callGlobal(name) {
        var fn = window[name];
        if (typeof fn === 'function') {
            return fn.apply(window, Array.prototype.slice.call(arguments, 1));
        }
        return undefined;
    }

    function intAttr(el, name) {
        var v = parseInt(el.getAttribute(name), 10);
        return isNaN(v) ? 0 : v;
    }

    /** data-ktp-action の実行（許可した値だけ）。 */
    function runAction(el, e, phase) {
        var action = el.getAttribute('data-ktp-action');
        var res;
        switch (action) {
            case 'reload':
                if (phase === 'click') {
                    window.location.reload();
                }
                break;
            case 'email-popup':
                if (phase === 'click') {
                    callGlobal('ktpwpShowEmailPopup', intAttr(el, 'data-order-id'));
                }
                break;
            case 'print-client-label':
                if (phase === 'click') {
                    e.preventDefault();
                    callGlobal('printClientAddressLabel');
                }
                break;
            case 'print-supplier-label':
                if (phase === 'click') {
                    e.preventDefault();
                    callGlobal('printSupplierAddressLabel');
                }
                break;
            case 'add-department':
                if (phase === 'click') {
                    callGlobal('addDepartment');
                }
                break;
            case 'delete-department':
                if (phase === 'click') {
                    callGlobal('deleteDepartment', intAttr(el, 'data-department-id'));
                }
                break;
            case 'department-select':
                if (phase === 'change') {
                    callGlobal('updateDepartmentSelection', intAttr(el, 'data-department-id'), el.checked);
                }
                break;
            case 'readonly-profile':
                if (phase === 'click') {
                    if (typeof window.ktpwpOpenReadonlyProfile === 'function') {
                        res = window.ktpwpOpenReadonlyProfile(el, e);
                        if (res === false) {
                            e.preventDefault();
                        }
                    } else {
                        e.preventDefault();
                    }
                }
                break;
            default:
                break;
        }
    }

    document.addEventListener('click', function (e) {
        var target = e.target;
        if (!target || target.nodeType !== 1) {
            return;
        }
        var el;

        // 確認ダイアログ（ボタン側。form 側は submit で処理する）
        el = up(target, function (n) {
            return n.tagName !== 'FORM' && n.hasAttribute('data-ktp-confirm');
        });
        if (el && !window.confirm(el.getAttribute('data-ktp-confirm'))) {
            e.preventDefault();
            return; // キャンセルしたら、行クリックなど後続の処理もしない
        }

        // 非表示ボタン
        el = up(target, hasAttr('data-ktp-hide-target'));
        if (el) {
            var hideEl = document.getElementById(el.getAttribute('data-ktp-hide-target'));
            if (hideEl) {
                hideEl.style.display = 'none';
            }
        }

        // 個別アクション
        el = up(target, function (n) {
            return n.hasAttribute('data-ktp-action');
        });
        if (el) {
            runAction(el, e, 'click');
        }

        // 一覧の行クリック
        el = up(target, function (n) {
            return n.classList && n.classList.contains('ktp-service-list-data-row') && n.hasAttribute('data-href');
        });
        if (el) {
            navigateRow(el);
        }

        // 仕事リストの行クリック
        el = up(target, function (n) {
            return n.classList && n.classList.contains('ktpwp_work_list_item') && n.hasAttribute('data-detail-url');
        });
        if (el && !insideInteractive(target, el)) {
            navigate(el.getAttribute('data-detail-url'));
        }
    });

    document.addEventListener('change', function (e) {
        var target = e.target;
        if (!target || target.nodeType !== 1) {
            return;
        }
        if (target.hasAttribute('data-ktp-autosubmit')) {
            submitForm(target.form);
        } else if (target.hasAttribute('data-ktp-autosubmit-form')) {
            submitForm(document.getElementById(target.getAttribute('data-ktp-autosubmit-form')));
        }
        if (target.hasAttribute('data-ktp-action')) {
            runAction(target, e, 'change');
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.nodeType !== 1 || form.tagName !== 'FORM') {
            return;
        }
        if (form.hasAttribute('data-ktp-prevent-submit')) {
            e.preventDefault();
            return;
        }
        if (form.hasAttribute('data-ktp-confirm') && !window.confirm(form.getAttribute('data-ktp-confirm'))) {
            e.preventDefault();
            return;
        }
        if (form.getAttribute('data-ktp-submit-check') === 'image-upload') {
            if (typeof window.checkImageUpload === 'function' && window.checkImageUpload(form) === false) {
                e.preventDefault();
            }
        }
    });

    document.addEventListener('keydown', function (e) {
        var target = e.target;
        if (!target || target.nodeType !== 1 || (e.key !== 'Enter' && e.key !== ' ')) {
            return;
        }
        var el = up(target, function (n) {
            return n.classList && n.classList.contains('ktpwp_work_list_item') && n.hasAttribute('data-detail-url');
        });
        if (el && !insideInteractive(target, el)) {
            e.preventDefault();
            navigate(el.getAttribute('data-detail-url'));
        }
    });

    // 画像の読み込み失敗時は代替画像へ（error は伝播しないのでキャプチャ段階で受ける）
    function applyFallback(img) {
        var fallback = img.getAttribute('data-ktp-fallback-src');
        if (!fallback || img.getAttribute('data-ktp-fallback-done') === '1') {
            return;
        }
        img.setAttribute('data-ktp-fallback-done', '1');
        img.src = fallback;
    }

    document.addEventListener('error', function (e) {
        var img = e.target;
        if (img && img.nodeType === 1 && img.tagName === 'IMG') {
            applyFallback(img);
        }
    }, true);

    // このスクリプトの読み込み前にすでに失敗していた画像も拾う
    function sweepBrokenImages() {
        var imgs = document.querySelectorAll('img[data-ktp-fallback-src]');
        for (var i = 0; i < imgs.length; i++) {
            if (imgs[i].complete && imgs[i].naturalWidth === 0) {
                applyFallback(imgs[i]);
            }
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', sweepBrokenImages);
    } else {
        sweepBrokenImages();
    }
})();
