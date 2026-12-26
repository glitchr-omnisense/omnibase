//
// What form-type-collection.js and form-type-array.js share.

/**
 * That HTML at the end of the entries. What is returned is `detail.added` of load.form_type: its querySelectorAll()
 * finds the new elements as well as what they hold - a field may be the whole entry (a password), an entry may have
 * several roots.
 */
export function append(entries, html) {

    var last = entries.lastElementChild;
    entries.insertAdjacentHTML("beforeend", html);

    var added = [];
    for (var e = last ? last.nextElementSibling : entries.firstElementChild; e; e = e.nextElementSibling) added.push(e);

    return {querySelectorAll: function (selector) {
        return added.flatMap(function (e) { return (e.matches(selector) ? [e] : []).concat(Array.from(e.querySelectorAll(selector))); });
    }};
}

/**
 * Bootstrap gives its collapse to one jQuery, the page's (window.jQuery): a bundle that has its own copy goes without
 * the animation - calling it there threw, and what followed was never done.
 */
export function collapse(elements, action) {

    if ($.fn.collapse) $(elements).collapse(action);
}
