(function () {
    'use strict';

    if (document.documentElement.dataset.locale !== 'en') {
        return;
    }

    const translations = window.BarbeariaTranslations || {};
    const phraseEntries = Object.entries(translations)
        .filter(function ([source]) { return /\s/.test(source); })
        .sort(function ([first], [second]) { return second.length - first.length; });

    function translateText(value) {
        const trimmed = value.trim();
        if (!trimmed) return value;

        if (Object.prototype.hasOwnProperty.call(translations, trimmed)) {
            const leading = value.slice(0, value.indexOf(trimmed));
            const trailing = value.slice(value.indexOf(trimmed) + trimmed.length);
            return leading + translations[trimmed] + trailing;
        }

        let result = value;
        phraseEntries.forEach(function ([source, translated]) {
            if (result.includes(source)) {
                result = result.split(source).join(translated);
            }
        });

        return result;
    }

    function translateSubtree(root) {
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        let node;
        while ((node = walker.nextNode())) {
            if (!node.nodeValue.trim()) continue;
            if (node.parentElement && node.parentElement.closest('script, style, textarea, .language-switch')) continue;
            node.nodeValue = translateText(node.nodeValue);
        }

        const elementRoot = root.nodeType === Node.ELEMENT_NODE ? root : document.body;
        elementRoot.querySelectorAll('[placeholder], [title], [aria-label], [data-loading-text], meta[name="description"], input[type="submit"], input[type="button"], input[type="reset"]').forEach(function (element) {
            ['placeholder', 'title', 'aria-label', 'data-loading-text', 'content', 'value'].forEach(function (attribute) {
                if (element.hasAttribute(attribute)) {
                    element.setAttribute(attribute, translateText(element.getAttribute(attribute)));
                }
            });
        });
    }

    translateSubtree(document.documentElement);

    const observer = new MutationObserver(function () {
        observer.disconnect();
        translateSubtree(document.body);
        observer.observe(document.documentElement, { childList: true, subtree: true, characterData: true });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true, characterData: true });
})();
