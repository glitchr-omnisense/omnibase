import $ from 'jquery';
window.jQuery = $;

//
// Apply form validation
window.addEventListener('load', function(event) {

    dispatchEvent(new Event("load.form_type"));
    dispatchEvent(new Event("load.collection_type"));
    dispatchEvent(new Event("load.array_type"));
});

$.fn.find_siblings = function (e = "") {
    return this.length ? $(this[0].parentNode).children(e).not(this[0]) : [];
};
$.fn.find_in_siblings = function (e = "") {
    return this.length ? $(this[0].parentNode).find(e).not(this[0]) : [];
};

window.addEventListener('load', function(event) {

    // A form's buttons are not all submitters. A field's own clear/reset
    // affordance, a toggle, a "show password" eye - anything the author put
    // there as a control rather than as the way out of the form - must not be
    // what Enter reaches for, or pressing Enter runs that control INSTEAD of
    // the search/save the reader asked for. [data-enter-ignore] is how such a
    // button opts out; everything without it keeps the previous behaviour.
    var SUBMIT = "[type=submit]:not([data-enter-ignore])";
    var BUTTON = "[type=button]:not([data-enter-ignore])";

    $("form :input").on("keydown", function(event){

        // Where several lines are written, Enter is the next line, never the way out of the form (it submitted
        // half a message, or its refusal moved the reader to another field).
        if($(event.target).is("textarea") || event.target.isContentEditable) return;

        // While a word is being converted (Japanese, Chinese, Korean), Enter ends the conversion: the form left in the
        // middle of a word. Safari says it by the key code alone.
        if(event.keyCode === 229 || (event.originalEvent && event.originalEvent.isComposing)) return;

        // On a button, Enter is that button: the browser presses it. With one other button beside it, the other was
        // pressed ("Refuse" for "Accept"). A file or a colour is chosen from a button too: it opens the chooser.
        if($(event.target).is("button, input[type=submit], input[type=image], input[type=button], input[type=reset], input[type=file], input[type=color]")) return;

        if(event.key === 'Enter') {

            var form = this.form ? $(this.form) : $(this).closest("form");
            if(form.length) {

                // Its form's buttons: one printed inside a form may be another's (form="...").
                var ours = function(buttons) {
                    return $(buttons).filter(function() { return !this.form || this.form === form[0]; });
                };

                var button = undefined;
                if (ours($(this).find_siblings(SUBMIT)).length == 1) {
                    button = ours($(this).find_siblings(SUBMIT));
                } else if (ours($(this).find_siblings(BUTTON)).length == 1) {
                    button = ours($(this).find_siblings(BUTTON));
                } else if (ours($(this).find_in_siblings(SUBMIT)).length == 1) {
                    button = ours($(this).find_in_siblings(SUBMIT));
                } else if (ours($(this).find_in_siblings(BUTTON)).length == 1) {
                    button = ours($(this).find_in_siblings(BUTTON));
                } else if ($(this).closest(SUBMIT).length == 1) {
                    button = $(this).closest(SUBMIT);
                } else if ($(this).closest(BUTTON).length == 1) {
                    button = $(this).closest(BUTTON);
                } else if(ours(form.find(SUBMIT)).length == 1) {
                    button = ours(form.find(SUBMIT));
                } else if(ours(form.find(BUTTON)).length == 1) {
                    button = ours(form.find(BUTTON));
                } else if(ours(form.find(SUBMIT)).length > 1) {
                    return false; // Prevent submission form submission due to ambiguity
                } else if(ours(form.find(BUTTON)).length > 1) {
                    return false; // Prevent submission form submission due to ambiguity
                }

                if(button != undefined) {

                    var isDisabled = button.prop("disabled");
                    if(!isDisabled) button.trigger("click");
                    return false; // Disable by default to prevent double submission, if a button is clicked ..
                }
            }
        }
    });

    $("form").addClass("needs-validation").attr("novalidate", "");
    $("form").on("submit", function(e) {

        // Disable form
        if (this.getAttribute("disabled") != null) return e.preventDefault();

        // Disable submitter to avoid double submission..
        var submitter = e.originalEvent ? e.originalEvent.submitter : undefined;
        if (submitter) {

            $(".tooltip").remove();
            $(".popover").remove();
        }

        if ( $(this).hasClass("needs-validation") && !$(submitter).hasClass("skip-validation")) {

            if (!this.checkValidity()) { 

                e.preventDefault();
                e.stopPropagation();

                var invalid = $(this).find(".form-control:invalid");
                if (invalid.length) {
                    var navPane = $(invalid[0]).closest(".tab-pane");

                    var navButton = $("#"+navPane.attr("aria-labelledby"));
                        navButton.one('shown.bs.tab', function() {
                            // `invalid`, not `invalidRequiredField`: that
                            // name is not defined in this scope, so the
                            // moment this callback ran it threw a
                            // ReferenceError and the field was never
                            // reported.
                            invalid[0].reportValidity();
                        });

                    var target = navButton.data("bs-target");
                    if (target) location.hash = target;
                }

            }

            var el = $(this).find(":invalid, .has-error");
            if (el.length) {

                // Flag elements as..
                $(this).addClass('was-validated');

                // parseFloat and a fallback, and the SCROLLING element rather
                // than the body: scroll-padding-top is "auto" unless a page
                // sets it, parseInt("auto") is NaN, and `offset().top - NaN`
                // is NaN. jQuery animated scrollTop towards NaN, which the
                // browser reads as 0, so every form the browser refused sent
                // the page to its very top - taking the field being complained
                // about off the screen with it. Reported on a site whose
                // header is a full screen of sky: "the form goes back up to
                // the sky and says nothing".
                var scroller = document.scrollingElement || document.documentElement;
                var padding = parseFloat(getComputedStyle(scroller).scrollPaddingTop) || 0;
                var top = Math.max(0, $(el[0]).offset().top - padding);

                // The reason, in the browser's own words. Every form here
                // carries `novalidate` (just above), so the browser will not
                // say anything by itself, and a refusal no one can see reads
                // as a button that does nothing - which is exactly how it was
                // reported. On the control: a form with `novalidate` answers
                // form.reportValidity() with nothing on WebKit.
                var say = function () { try { el[0].reportValidity(); } catch (e) {} };

                // Only when the field is not already on screen: the bubble is
                // dismissed by any scrolling, so a scroll that was not needed
                // takes the message away with it. And after the scroll, never
                // before, for the same reason.
                var box = el[0].getBoundingClientRect();
                var height = window.innerHeight || document.documentElement.clientHeight;

                if (box.top >= 0 && box.bottom <= height) say();
                else $([document.documentElement, document.body]).animate({scrollTop: top}).promise().done(say);
            }
        }
    });
});

