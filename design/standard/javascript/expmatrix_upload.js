/**
 * Upload from the browser straight to the bucket (expmatrix.ini BrowserUpload=enabled). The server signs one upload for one
 * new key; the key goes into the path field of the form. The bucket needs a CORS rule for POST from this site.
 */
(function () {
    'use strict';

    function text(box, name) {
        return box.getAttribute('data-text-' + name) || '';
    }

    function send(box, signed, file) {
        return new Promise(function (resolve, reject) {
            var data = new FormData();
            Object.keys(signed.fields).forEach(function (name) {
                data.append(name, signed.fields[name]);
            });
            data.append('file', file);
            var request = new XMLHttpRequest();
            var bar = box.querySelector('progress');
            request.open('POST', signed.url);
            request.upload.addEventListener('progress', function (event) {
                if (event.lengthComputable) {
                    bar.max = event.total;
                    bar.value = event.loaded;
                }
            });
            request.onload = function () {
                if (request.status === 201) {
                    resolve();
                } else {
                    reject(new Error(text(box, 'failed')));
                }
            };
            request.onerror = function () {
                reject(new Error(text(box, 'failed')));
            };
            request.send(data);
        });
    }

    function start(box) {
        var input = box.querySelector('input[type="file"]');
        var state = box.querySelector('[role="status"]');
        var bar = box.querySelector('progress');
        var file = input.files[0];
        if (!file) {
            return;
        }
        var body = new URLSearchParams();
        body.append('name', file.name);
        body.append('size', String(file.size));
        var token = box.closest('form').querySelector('input[name="ezxform_token"]');
        if (token) {
            body.append('ezxform_token', token.value);
        }
        state.textContent = text(box, 'running');
        bar.hidden = false;
        fetch(box.getAttribute('data-url'), {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: body})
            .then(function (answer) {
                return answer.json();
            })
            .then(function (answer) {
                var signed = answer.content || {};
                if (!signed.url) {
                    throw new Error(signed.error || answer.error_text || text(box, 'failed'));
                }
                return send(box, signed, file).then(function () {
                    document.getElementById(box.getAttribute('data-path-field')).value = signed.fields.key;
                    input.value = '';
                    state.textContent = text(box, 'done');
                });
            })
            .catch(function (error) {
                state.textContent = error.message;
            })
            .then(function () {
                bar.hidden = true;
            });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-expmatrix-start]');
        if (button) {
            event.preventDefault();
            start(button.closest('[data-expmatrix]'));
        }
    });
}());
