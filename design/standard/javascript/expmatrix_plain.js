/** The plain file field: a file that is too large is taken out again before the browser sends it, and the field says why. */
document.addEventListener('change', function (event) {
    'use strict';
    var field = event.target;
    if (!field.matches || !field.matches('input[data-expmatrix-most]')) {
        return;
    }
    var large = field.files.length > 0 && field.files[0].size > Number(field.getAttribute('data-expmatrix-most'));
    var place = field.parentNode.querySelector('[data-expmatrix-too-large]');
    // the text comes into a place that is there already, or a screen reader would not read it
    place.textContent = large ? field.files[0].name + ': ' + field.getAttribute('data-text-toolarge') : '';
    if (large) {
        field.value = '';
        field.setAttribute('aria-invalid', 'true');
    } else {
        field.removeAttribute('aria-invalid');
    }
});
