// The one text matcher of every search box (#134), the browser twin of src/TextMatch.php: a text
// matches when it holds every word of the query, in any order, ignoring case and accents.
(function () {
    'use strict';
    const FOLD = { 'ß': 'ss', 'ø': 'o', 'æ': 'ae', 'œ': 'oe', 'ł': 'l', 'đ': 'd', 'ð': 'd', 'þ': 'th', 'ı': 'i' };

    function normalize(text) {
        return String(text)
            .toLowerCase()
            .replace(/[ßøæœłđðþı]/g, (c) => FOLD[c])
            .normalize('NFD')
            .replace(/\p{Mn}+/gu, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function words(query) {
        const q = normalize(query);
        return q === '' ? [] : q.split(' ');
    }

    // text: the searched text; query: what was typed (or its words() already)
    function matches(text, query) {
        const list = Array.isArray(query) ? query : words(query);
        const haystack = normalize(text);
        return list.every((word) => haystack.includes(word));
    }

    window.StudstashMatch = { normalize, words, matches };
})();
