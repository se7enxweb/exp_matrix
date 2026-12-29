/**
 * The upload queue of Exponential Matrix (expmatrix/uploads.tpl), in the file manager and in the edit form.
 *
 * Each file goes to expmatrix/panel, a few at a time; a large one in parts, and parts the bucket has are not sent again. The figures are bytes the browser has sent and bytes of files the server
 * has found in the bucket; 100 % only when every file was found there. A lost connection and a busy server are tried again
 * after growing pauses; an ended session makes the queue wait. No key and no signature is here.
 */
(function () {
    'use strict';

    var TRIES = 7;
    var STALL = 60;             // seconds without a byte, then the file or part is sent again
    var ANSWER = 300;           // seconds without an answer after the last byte
    var NAMES = 200;            // names in one question to the server

    function now() {
        return Date.now() / 1000;
    }

    function make(name, className, text) {
        var node = document.createElement(name);
        node.className = className || '';
        if (text !== undefined) {
            node.textContent = text;
        }
        if (name === 'button') {
            node.type = 'button';
        }
        return node;
    }

    function Uploads(box) {
        this.box = box;
        this.entries = [];
        this.running = false;
        this.started = false;
        this.paused = false;
        this.session = 0;               // since when the queue waits for a new sign-in
        this.atOnce = Math.max(1, Math.min(6, Number(box.getAttribute('data-at-once')) || 3));
        this.hold = 0;                  // no new request before
        this.samples = [];
        this.spoken = {text: '', time: 0, step: -1};
        this.arrived = [];
        this.freshToken = '';
        this.partSize = Number(box.getAttribute('data-part-size')) || 0;
    }

    Uploads.prototype = {
        part: function (name) {
            return this.box.querySelector('[data-up="' + name + '"]');
        },

        text: function (name, values) {
            return (this.box.getAttribute('data-text-' + name) || '').replace(/%([a-z]+)/g, function (whole, key) {
                return values && Object.prototype.hasOwnProperty.call(values, key) ? values[key] : whole;
            });
        },

        bytes: function (size) {
            var units = ['B', 'KB', 'MB', 'GB', 'TB'];
            var unit = 0;
            while (size >= 1024 && unit < 4) {
                size /= 1024;
                unit++;
            }
            return size.toLocaleString(document.documentElement.lang || undefined, {maximumFractionDigits: unit > 1 ? 1 : 0}) + ' ' + units[unit];
        },

        time: function (seconds) {
            seconds = Math.max(1, Math.round(seconds));
            if (seconds < 60) {
                return this.text('timeseconds', {seconds: seconds});
            }
            if (seconds < 3600) {
                return this.text('timeminutes', {minutes: Math.floor(seconds / 60), seconds: seconds % 60});
            }
            return this.text('timehours', {hours: Math.floor(seconds / 3600), minutes: Math.floor(seconds % 3600 / 60)});
        },

        in: function () {
            var states = Array.prototype.slice.call(arguments);
            return this.entries.filter(function (entry) {
                return states.indexOf(entry.state) >= 0;
            });
        },

        // ---- the server

        token: function () {
            var input = this.box.closest('form') ? this.box.closest('form').querySelector('input[name="ezxform_token"]') : null;
            input = input || document.querySelector('input[name="ezxform_token"]');
            var meta = document.querySelector('meta[name="csrf-token"]');
            var title = document.getElementById('ezxform_token_js');
            return this.freshToken || (input ? input.value : meta ? meta.content : title ? title.title : '');
        },

        /** One POST. Resolves with the answer; rejects with {again: whether to try again, session, reason, wait} */
        post: function (action, fields, watch) {
            var uploads = this;
            return new Promise(function (resolve, reject) {
                var data = new FormData();
                var request = new XMLHttpRequest();
                Object.keys(fields).forEach(function (name) {
                    data.append(name, fields[name]);
                });
                data.append('ezxform_token', uploads.token());
                request.open('POST', uploads.box.getAttribute('data-url') + '/' + action);
                request.setRequestHeader('Accept', 'application/json');
                request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                request.onload = function () {
                    var answer = null;
                    try {
                        answer = JSON.parse(request.responseText);
                    } catch (error) {
                        answer = null;
                    }
                    var status = request.status;
                    if (status === 200 && answer && answer.error && !answer.again) {
                        reject({reason: answer.error, taken: answer.taken});
                    } else if (status === 200 && answer && !answer.error) {
                        resolve(answer);
                    } else if (status === 401 || status === 403 || (status === 200 && !answer)) {      // 200: the sign-in page
                        reject({session: true, reason: uploads.text('refused') + ' (' + status + ')'});
                    } else if (status === 429 || status >= 500 || (answer && answer.again)) {
                        reject({again: true, slow: status === 429 || status === 503, reason: uploads.text('busy', {status: status === 200 ? 'S3' : status}), wait: Number(request.getResponseHeader('Retry-After')) || 0});
                    } else if (status === 413) {
                        reject({reason: uploads.text('toolarge')});
                    } else {
                        reject({reason: uploads.text('refused') + ' (' + status + ')'});
                    }
                };
                request.onerror = function () {
                    reject({again: true, reason: uploads.text('lost')});
                };
                request.onabort = function () {
                    reject({aborted: true, again: true, reason: uploads.text('lost')});
                };
                if (watch) {
                    watch(request);
                }
                request.send(data);
            });
        },

        // ---- the queue

        add: function (files) {
            var uploads = this;
            var folder = this.box.getAttribute('data-folder');
            var most = Number(this.box.getAttribute('data-max-size'));
            var list = this.part('queue');
            Array.prototype.forEach.call(files, function (file) {
                if (file.name === '.DS_Store' || file.name === 'Thumbs.db') {
                    return;
                }
                var entry = {file: file, folder: folder, name: file.name, size: file.size, sent: 0, state: 'new', tries: 0, since: now(), item: make('li')};
                uploads.line(entry);
                list.appendChild(entry.item);
                uploads.entries.push(entry);
                if (file.size > most) {
                    uploads.end(entry, 'failed', uploads.text('toolarge'));
                    entry.final = true;
                }
            });
            this.look();
            this.tick();
        },

        line: function (entry) {
            var uploads = this;
            var name = make('span', 'a4-expmatrix-file', entry.name);
            name.title = entry.name;
            name.dir = 'auto';
            entry.nameNode = name;
            entry.stateNode = make('span', 'a4-meta');
            entry.button = make('button', 'a4-icon-btn');
            entry.icon = make('span', 'a4-icon a4-bi-x-lg');
            entry.icon.setAttribute('aria-hidden', 'true');
            entry.button.appendChild(entry.icon);
            entry.button.addEventListener('click', function () {
                if (entry.state === 'failed' || entry.state === 'cancelled') {
                    uploads.again([entry]);
                } else {
                    uploads.cancel([entry]);
                }
            });
            entry.bar = make('div', 'a4-meter');
            entry.bar.setAttribute('aria-hidden', 'true');
            entry.bar.appendChild(make('span'));
            [name, make('span', 'a4-meta a4-nowrap', this.bytes(entry.size)), entry.button, entry.stateNode, entry.bar].forEach(function (node) {
                entry.item.appendChild(node);
            });
        },

        /** Asks the server about the names of new files, many at once */
        look: function () {
            var uploads = this;
            var first = this.in('new')[0];
            if (this.looking || !first || this.paused || this.session) {
                return;
            }
            var some = this.in('new').filter(function (entry) { return entry.folder === first.folder; }).slice(0, NAMES);
            this.looking = now();
            this.post('names', {folder: first.folder, names: JSON.stringify(some.map(function (entry) { return entry.file.name; }))}).then(function (answer) {
                some.forEach(function (entry, index) {
                    var row = answer.names[index];
                    if (entry.state !== 'new') {
                        return;
                    }
                    if (row.error) {
                        uploads.end(entry, 'failed', row.error);
                        entry.final = true;
                        return;
                    }
                    entry.free = row.free;
                    entry.target = row.folder || entry.folder;      // UniqueFolder=enabled: a folder for this file alone
                    // two files of one name, from two folders that were dropped
                    while (!row.folder && uploads.takenHere(entry, entry.free)) {
                        entry.free = uploads.nextName(row.name, entry.free);
                    }
                    entry.name = row.taken || entry.free !== row.free ? entry.free : row.name;
                    if (row.taken || entry.free !== row.free) {
                        entry.state = 'taken';
                    } else {
                        entry.state = 'waiting';
                        uploads.rename(entry);
                    }
                });
                uploads.lookTries = 0;
            }).catch(function (problem) {
                if (problem.session) {
                    uploads.waitForSession();
                } else if (problem.again && (uploads.lookTries = (uploads.lookTries || 0) + 1) < TRIES) {
                    uploads.lookLater = {until: now() + uploads.pauseFor(uploads.lookTries, problem.wait), reason: problem.reason};
                } else {
                    some.forEach(function (entry) {
                        if (entry.state === 'new') {
                            uploads.end(entry, 'failed', problem.reason);
                        }
                    });
                    uploads.lookTries = 0;
                }
            }).then(function () {
                uploads.looking = 0;
                if (!uploads.lookLater) {
                    uploads.look();
                }
                uploads.tick();
            });
        },

        takenHere: function (entry, name) {
            return this.entries.some(function (other) {
                return other !== entry && other.folder === entry.folder && other.state !== 'new' && other.state !== 'cancelled' && !other.final && other.name === name;
            });
        },

        /** name.pdf, name-1.pdf ...: the one after `last`; a number that belongs to the name itself stays */
        nextName: function (name, last) {
            var dot = name.lastIndexOf('.');
            var stem = dot < 0 ? name : name.slice(0, dot);
            var number = last === name ? 0 : Number(last.slice(stem.length + 1, last.length - (name.length - stem.length)));
            return stem + '-' + (number + 1) + name.slice(stem.length);
        },

        rename: function (entry) {
            entry.nameNode.textContent = entry.name;
            entry.nameNode.title = entry.name;
        },

        answerConflict: function (keep) {
            var uploads = this;
            this.in('taken').forEach(function (entry) {
                if (keep) {
                    entry.state = 'waiting';
                    uploads.rename(entry);
                } else {
                    uploads.end(entry, 'cancelled');
                }
            });
            this.tick();
        },

        end: function (entry, state, reason) {
            entry.state = state;
            entry.reason = reason || '';
            entry.sent = state === 'done' ? entry.size : state === 'cancelled' ? 0 : entry.confirmed || 0;
            entry.request = null;
            entry.storing = 0;
        },

        start: function () {
            this.started = true;
            this.paused = false;
            this.samples = [];
            this.finished = false;
            this.look();
            this.tick();
        },

        /** Fills the free places */
        next: function () {
            var uploads = this;
            if (!this.started || this.paused || this.session || this.hold > now()) {
                return;
            }
            var free = this.atOnce - this.in('uploading', 'checking').length;
            this.in('waiting', 'retry').some(function (entry) {
                if (free < 1) {
                    return true;
                }
                if (entry.state === 'waiting' || entry.until <= now()) {
                    uploads.send(entry);
                    free--;
                }
                return false;
            });
        },

        send: function (entry) {
            var uploads = this;
            entry.state = 'uploading';
            entry.sent = entry.confirmed || 0;
            entry.since = entry.moved = now();
            var turn = entry.turn = {};
            (this.partSize && entry.size > this.partSize ? this.inParts(entry, turn) : this.whole(entry, turn)).then(function (answer) {
                if (entry.turn !== turn) {
                    return;
                }
                entry.ticket = null;
                uploads.end(entry, 'done');
                uploads.arrived.push(answer.key);
            }, function (problem) {
                if (entry.turn !== turn) {
                    return;
                }
                entry.request = null;
                entry.storing = 0;
                entry.sent = entry.confirmed || 0;
                if (problem.session && !entry.refusedTwice) {
                    entry.state = 'waiting';
                    entry.refusedTwice = uploads.sessionEnded;      // a new sign-in did not help: no endless circle
                    entry.tries = entry.tries || 1;
                    uploads.waitForSession();
                } else if (problem.taken) {
                    entry.state = 'new';            // somebody was faster with this name: ask again
                    entry.ticket = null;
                    entry.confirmed = entry.sent = 0;
                    uploads.look();
                } else if (problem.again && ++entry.tries < TRIES) {
                    entry.state = 'retry';
                    entry.reason = entry.stalled ? uploads.text('stalled', {seconds: entry.stalled}) : problem.reason;
                    entry.until = now() + uploads.pauseFor(entry.tries, problem.wait);
                    if (problem.slow) {             // the server wants less: nothing new until then
                        uploads.hold = Math.max(uploads.hold, entry.until);
                    }
                } else {
                    uploads.end(entry, 'failed', problem.reason);
                }
                entry.stalled = 0;
            }).then(function () {
                uploads.tick();
            });
        },

        /** Watches one request: `before` bytes were there already, `size` are in it. `sent` is called after the last byte */
        watch: function (entry, turn, before, size, sent) {
            return function (request) {
                entry.request = request;
                entry.storing = 0;
                entry.since = entry.moved = now();
                request.upload.addEventListener('progress', function (event) {
                    if (entry.turn !== turn || !event.lengthComputable) {
                        return;
                    }
                    // the form around the file is a few hundred bytes: only the file counts
                    var bytes = before + Math.max(0, Math.min(size, event.loaded - (event.total - size)));
                    if (bytes > entry.sent) {
                        entry.moved = now();
                    }
                    entry.sent = bytes;
                });
                request.upload.addEventListener('load', function () {
                    if (entry.turn === turn && entry.state === 'uploading') {
                        entry.since = now();
                        sent();
                    }
                });
            };
        },

        whole: function (entry, turn) {
            return this.post('upload', {folder: entry.target, ClassAttribute: this.box.getAttribute('data-class-attribute'), name: entry.name, size: String(entry.size),
                                        again: entry.tries ? '1' : '', UploadFile: entry.file}, this.watch(entry, turn, 0, entry.size, function () {
                entry.sent = entry.size;
                entry.state = 'checking';
            }));
        },

        inParts: function (entry, turn) {
            var uploads = this;
            var there = {};
            var stop = function () {
                return Promise.reject({aborted: true});
            };
            var ask = function (action, more, watch) {
                if (entry.turn !== turn) {
                    return stop();
                }
                return uploads.post(action, Object.assign({}, entry.ticket, more), watch || function (request) { entry.request = request; });
            };
            var begin = function () {
                entry.ticket = null;
                entry.confirmed = entry.sent = 0;
                return uploads.post('begin', {folder: entry.target, name: entry.name, size: String(entry.size), ClassAttribute: uploads.box.getAttribute('data-class-attribute')}, function (request) { entry.request = request; }).then(function (ticket) {
                    entry.ticket = ticket;
                    if (entry.turn !== turn && entry.state === 'cancelled') {
                        uploads.dropParts(entry);
                    }
                });
            };
            var sizeOf = function (number) {
                return Math.min(entry.ticket.part, entry.size - (number - 1) * entry.ticket.part);
            };
            var next = function () {
                var all = Math.ceil(entry.size / entry.ticket.part);
                var number = 1;
                while (there[number]) {
                    number++;
                }
                entry.confirmed = Object.keys(there).reduce(function (sum, one) { return sum + sizeOf(Number(one)); }, 0);
                if (entry.turn !== turn) {
                    return stop();
                }
                entry.sent = entry.confirmed;
                if (number > all) {
                    entry.state = 'checking';
                    entry.storing = 0;
                    entry.since = now();
                    return ask('end', {});
                }
                var from = (number - 1) * entry.ticket.part;
                return ask('part', {number: String(number), PartFile: entry.file.slice(from, from + sizeOf(number))}, uploads.watch(entry, turn, entry.confirmed, sizeOf(number), function () {
                    entry.storing = number;
                    entry.parts = all;
                })).then(function () {
                    there[number] = true;
                    entry.tries = 1;                // it goes on: a new count of tries for the next part
                    entry.refusedTwice = false;
                    return next();
                });
            };
            if (!entry.ticket) {
                return begin().then(next);
            }
            return ask('parts', {}).then(function (answer) {
                if (answer.key) {
                    return answer;                  // it was finished, only the answer was lost
                }
                if (answer.gone) {
                    return begin().then(next);
                }
                answer.parts.forEach(function (number) {
                    there[number] = true;
                });
                return next();
            });
        },

        /** The bucket forgets the parts. When that does not work now, the site does it after some days */
        dropParts: function (entry) {
            if (entry.ticket) {
                this.post('drop', entry.ticket).catch(function () {
                    return null;
                });
                entry.ticket = null;
                entry.confirmed = 0;
            }
        },

        /** 2, 4, 8 ... 60 seconds, or what the server asks for */
        pauseFor: function (tries, wait) {
            return Math.min(120, Math.max(wait || 0, Math.min(60, Math.pow(2, tries))));
        },

        pause: function () {
            var uploads = this;
            this.paused = true;
            this.in('uploading').forEach(function (entry) {
                entry.turn = null;
                entry.request.abort();
                uploads.back(entry);
            });
            this.tick();
        },

        /** A file that was stopped waits again; whether it had arrived all the same is seen at the next try */
        back: function (entry) {
            entry.state = 'waiting';
            entry.request = null;
            entry.storing = 0;
            entry.sent = entry.confirmed || 0;
            entry.tries = entry.tries || 1;
        },

        cancel: function (entries) {
            var uploads = this;
            entries.forEach(function (entry) {
                if (['done', 'failed', 'cancelled', 'checking'].indexOf(entry.state) >= 0) {
                    return;             // while the server checks, the file is on its way into the bucket already
                }
                entry.turn = null;
                if (entry.request) {
                    entry.request.abort();
                    entry.tries = entry.tries || 1;
                }
                uploads.dropParts(entry);
                uploads.end(entry, 'cancelled');
            });
            this.tick();
        },

        again: function (entries) {
            entries.forEach(function (entry) {
                if (entry.final) {
                    return;
                }
                entry.state = entry.free ? 'waiting' : 'new';
                entry.tries = entry.tries ? 1 : 0;
                entry.refusedTwice = false;
            });
            this.start();
        },

        // ---- an ended session

        waitForSession: function () {
            if (!this.session) {
                this.session = now();
                this.nextAsk = now();
            }
        },

        askSession: function () {
            var uploads = this;
            this.nextAsk = Infinity;
            fetch(this.box.getAttribute('data-url') + '/token', {credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}}).then(function (response) {
                return response.ok ? response.json() : null;
            }).catch(function () {
                return null;
            }).then(function (answer) {
                if (answer && answer.token) {
                    uploads.freshToken = answer.token;
                    uploads.session = 0;
                    uploads.sessionEnded = true;
                    uploads.look();
                } else {
                    uploads.nextAsk = now() + 5;
                }
                uploads.tick();
            });
        },

        // ---- what is shown. Everything comes from the entries, twice a second while something is to do

        figures: function () {
            var counted = this.entries.filter(function (entry) { return entry.state !== 'cancelled' && !entry.final; });
            var sum = {total: 0, sent: 0, files: counted.length, done: 0};
            counted.forEach(function (entry) {
                sum.total += entry.size;
                sum.sent += entry.sent;
                sum.done += entry.state === 'done' ? 1 : 0;
            });
            // small files count too when all are empty; 100 only when all of them are in the bucket
            var part = sum.total ? sum.sent / sum.total : sum.files ? sum.done / sum.files : 0;
            sum.percent = sum.files && sum.done === sum.files ? 100 : Math.min(99, Math.floor(part * 100));
            return sum;
        },

        tick: function () {
            var uploads = this;
            var time = now();
            if (this.lookLater && this.lookLater.until <= time && !this.paused) {
                this.lookLater = null;
                this.look();
            }
            if (this.session && this.nextAsk <= time) {
                this.askSession();
            }
            this.in('uploading', 'checking').forEach(function (entry) {
                var answer = entry.storing || entry.state === 'checking';
                if (entry.request && time - (answer ? entry.since : entry.moved) > (answer ? ANSWER : STALL)) {
                    entry.stalled = Math.round(time - (answer ? entry.since : entry.moved));
                    entry.request.abort();
                }
            });
            this.next();
            this.show();
            var open = this.entries.length && this.in('done', 'failed', 'cancelled').length < this.entries.length;
            if (open && !this.timer) {
                this.timer = window.setInterval(function () { uploads.tick(); }, 500);
            } else if (!open && this.timer) {
                window.clearInterval(this.timer);
                this.timer = null;
            }
            if (!open && this.started && !this.finished) {
                this.finished = true;
                this.started = false;
                var keys = this.arrived;
                this.arrived = [];
                if (keys.length) {      // for the page around it: the keys of the files that arrived since the last time
                    this.box.dispatchEvent(new CustomEvent('expmatrix:arrived', {bubbles: true, detail: keys}));
                }
            }
        },

        stateText: function (entry) {
            var seconds = Math.max(0, Math.round(now() - entry.since));
            switch (entry.state) {
            case 'new':
                return this.text('looking');
            case 'uploading':
                if (entry.storing) {
                    return this.text('storing', {part: entry.storing, parts: entry.parts, seconds: seconds});
                }
                return this.text('uploading', {percent: entry.size ? Math.min(99, Math.floor(entry.sent / entry.size * 100)) : 0});
            case 'checking':
                return this.text('checking', {seconds: seconds});
            case 'retry':
                return this.text('retry', {reason: entry.reason, seconds: Math.max(0, Math.ceil(entry.until - now())), 'tries': TRIES, 'try': entry.tries + 1});
            case 'failed':
                return this.text('failed', {reason: entry.reason});
            }
            return this.text(entry.state);
        },

        showEntry: function (entry) {
            var text = this.stateText(entry);
            var percent = entry.state === 'done' ? 100 : entry.size ? Math.min(99, entry.sent / entry.size * 100) : 0;
            var look = text + '|' + percent + '|' + entry.name;
            if (entry.look === look) {
                return;
            }
            entry.look = look;
            entry.stateNode.textContent = text;
            entry.stateNode.className = entry.state === 'done' ? 'a4-ok-text' : entry.state === 'failed' ? 'a4-bad-text' : 'a4-meta';
            entry.bar.classList.toggle('is-ok', entry.state === 'done');
            entry.bar.classList.toggle('is-moving', entry.state === 'uploading' || entry.state === 'checking');
            entry.bar.hidden = ['uploading', 'checking', 'done'].indexOf(entry.state) < 0;
            entry.bar.style.setProperty('--a4-pct', percent);
            var again = (entry.state === 'failed' || entry.state === 'cancelled') && !entry.final;
            entry.button.hidden = entry.state === 'done' || entry.state === 'checking' || !!entry.final;
            entry.icon.className = 'a4-icon a4-bi-' + (again ? 'arrow-clockwise' : 'x-lg');
            entry.button.title = this.text(again ? 'retryone' : 'cancelone', {name: entry.name});
            entry.button.setAttribute('aria-label', entry.button.title);
        },

        /** The sentence above the bar: what happens now, with seconds that count when no byte moves */
        sentence: function (sum) {
            var time = now();
            var up = this.in('uploading');
            var retry = this.in('retry').sort(function (a, b) { return a.until - b.until; })[0];
            var waiting = this.in('waiting', 'retry').length;
            if (this.session) {
                return this.text('nowsession', {seconds: Math.round(time - this.session)});
            }
            if (this.paused) {
                return this.text('nowpaused', {n: waiting});
            }
            if (up.length && up.every(function (entry) { return entry.storing; })) {
                return this.text('nowstoring', {seconds: Math.round(time - Math.min.apply(null, up.map(function (entry) { return entry.since; })))});
            }
            if (up.length) {
                up = up.filter(function (entry) { return !entry.storing; });
                var still = Math.round(time - Math.max.apply(null, up.map(function (entry) { return entry.moved; })));
                return still >= 5 ? this.text('nowstalled', {seconds: still, limit: STALL}) : this.text('nownames', {names: up.map(function (entry) { return entry.name; }).join(', ')});
            }
            if (this.in('checking').length) {
                return this.text('nowchecking', {seconds: Math.round(time - Math.min.apply(null, this.in('checking').map(function (entry) { return entry.since; })))});
            }
            if (this.lookLater) {
                return this.text('nowretry', {reason: this.lookLater.reason, seconds: Math.max(0, Math.ceil(this.lookLater.until - time))});
            }
            if (this.started && retry) {
                return this.text('nowretry', {reason: retry.reason, seconds: Math.max(0, Math.ceil(retry.until - time))});
            }
            if (this.looking) {
                return this.text('nowlooking', {seconds: Math.round(time - this.looking)});
            }
            if (waiting || this.in('taken').length) {
                return this.text('nowready', {n: waiting});
            }
            var failed = this.in('failed').length;
            var cancelled = this.in('cancelled').length;
            return this.text('summary', {done: sum.done, files: this.entries.length}) + (failed || cancelled ? ' ' + this.text('summarybad', {failed: failed, cancelled: cancelled}) : '');
        },

        /** Bytes a second over the last ten seconds; none when nothing moved */
        speed: function (sum) {
            var time = now();
            var last = this.samples[this.samples.length - 1];
            if (last && sum.sent < last[1]) {
                this.samples = [];              // a file starts again
            }
            this.samples.push([time, sum.sent]);
            while (this.samples.length > 2 && time - this.samples[0][0] > 10) {
                this.samples.shift();
            }
            var first = this.samples[0];
            return time - first[0] >= 1 ? (sum.sent - first[1]) / (time - first[0]) : 0;
        },

        show: function () {
            var uploads = this;
            var sum = this.figures();
            var busy = this.in('uploading', 'checking').length > 0;
            this.entries.forEach(function (entry) { uploads.showEntry(entry); });
            this.part('status').hidden = !this.entries.length;
            if (!this.entries.length) {
                return;
            }
            var bar = this.part('bar');
            var sentence = this.sentence(sum);
            this.part('now').textContent = sentence;
            bar.style.setProperty('--a4-pct', sum.percent);
            bar.setAttribute('aria-valuenow', sum.percent);
            var figures = [this.text('figures', {percent: sum.percent, sent: this.bytes(sum.sent), total: this.bytes(sum.total), done: sum.done, files: sum.files})];
            if (this.in('uploading').length) {
                var speed = this.speed(sum);
                if (speed > 0) {
                    figures.push(this.text('speed', {speed: this.bytes(speed)}));
                    figures.push(this.text('left', {time: this.time((sum.total - sum.sent) / speed)}));
                }
            } else {
                this.samples = [];
            }
            this.part('figures').textContent = figures.join(' - ');
            bar.setAttribute('aria-valuetext', figures[0]);
            var active = this.started && !this.finished;
            var open = this.in('new', 'taken', 'waiting', 'retry', 'uploading', 'checking').length;
            bar.classList.toggle('is-moving', busy || !!this.session || (active && open > 0 && !this.paused));
            bar.classList.toggle('is-ok', sum.percent === 100 && !open);
            bar.classList.toggle('is-bad', !open && this.in('failed').length > 0);
            this.action('start', !active && !this.paused && this.in('waiting', 'new', 'retry').length > 0);
            this.action('pause', active && !this.paused && open > 0);
            this.action('continue', this.paused && open > 0);
            this.action('retry', !busy && this.in('failed').some(function (entry) { return !entry.final; }));
            this.action('cancel', this.in('new', 'taken', 'waiting', 'retry', 'uploading').length > 0);
            this.action('clear', !open);
            var taken = this.in('taken');
            this.part('conflict').hidden = !taken.length || !!this.looking || this.in('new').length > 0;
            this.part('conflicttext').textContent = taken.length ? this.text('conflict', {n: taken.length, names: taken.slice(0, 10).map(function (entry) { return entry.file.name; }).join(', ') + (taken.length > 10 ? ' ...' : '')}) : '';
            this.speak(sum, sentence, open);
        },

        action: function (name, shown) {
            this.box.querySelector('[data-up-do="' + name + '"]').hidden = !shown;
        },

        /** For screen readers: a new situation at once, the percentage each quarter, never more often than every ten seconds */
        speak: function (sum, sentence, open) {
            var kind = this.session ? 'session' : this.paused ? 'paused' : !open ? 'end' : this.in('uploading').length ? 'up' : this.in('checking').length ? 'up' : this.in('retry').length ? 'retry' : 'ready';
            var step = kind === 'up' ? Math.floor(sum.percent / 25) : -1;
            if ((kind !== this.spoken.kind || step !== this.spoken.step) && (kind === 'end' || kind === 'session' || now() - this.spoken.time > 10)) {
                this.spoken = {kind: kind, step: step, time: now()};
                this.part('spoken').textContent = kind === 'up' ? this.part('figures').textContent : sentence;
            }
        },

        clear: function () {
            this.entries.forEach(this.dropParts, this);      // of failed ones
            this.entries = [];
            this.part('queue').textContent = '';
            this.spoken = {kind: '', step: -1, time: 0};
            this.show();
        },

        // ---- files that are dropped, with those inside of folders

        dropped: function (transfer) {
            var uploads = this;
            var entries = Array.prototype.map.call(transfer.items || [], function (item) {
                return item.kind === 'file' && item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
            }).filter(Boolean);
            if (!entries.some(function (entry) { return entry.isDirectory; })) {
                this.add(transfer.files);
                return;
            }
            var all = function (some) {
                return Promise.all(some.map(read)).then(function (lists) {
                    return Array.prototype.concat.apply([], lists);
                });
            };
            var read = function (entry) {
                if (entry.isFile) {
                    return new Promise(function (resolve) {
                        entry.file(function (file) { resolve([file]); }, function () { resolve([]); });
                    });
                }
                var reader = entry.createReader();
                var found = [];
                var step = function () {
                    return new Promise(function (resolve, reject) {
                        reader.readEntries(resolve, reject);
                    }).then(function (some) {
                        found = found.concat(some);
                        return some.length ? step() : all(found);       // a browser gives 100 at a time
                    });
                };
                return step();
            };
            all(entries).then(function (files) {
                uploads.add(files);
            });
        },

        begin: function () {
            var uploads = this;
            var box = this.box;
            var input = this.part('files');
            var drop = this.part('drop');
            var doing = {
                start: function () { uploads.start(); },
                pause: function () { uploads.pause(); },
                'continue': function () { uploads.start(); },
                retry: function () { uploads.again(uploads.in('failed')); },
                cancel: function () { uploads.cancel(uploads.entries); },
                clear: function () { uploads.clear(); input.focus(); },
                keepboth: function () { uploads.answerConflict(true); },
                leaveout: function () { uploads.answerConflict(false); }
            };
            box.addEventListener('click', function (event) {
                var button = event.target.closest('[data-up-do]');
                if (button) {
                    event.preventDefault();
                    doing[button.getAttribute('data-up-do')]();
                }
            });
            input.addEventListener('change', function (event) {
                event.stopPropagation();
                uploads.add(Array.prototype.slice.call(input.files));
                input.value = '';
            });
            ['dragenter', 'dragover'].forEach(function (name) {
                drop.addEventListener(name, function (event) {
                    event.preventDefault();
                    drop.classList.add('is-over');
                });
            });
            drop.addEventListener('dragleave', function (event) {
                if (!drop.contains(event.relatedTarget)) {
                    drop.classList.remove('is-over');
                }
            });
            drop.addEventListener('drop', function (event) {
                event.preventDefault();
                drop.classList.remove('is-over');
                uploads.dropped(event.dataTransfer);
            });
            window.addEventListener('beforeunload', function (event) {
                if (uploads.started && uploads.in('new', 'taken', 'waiting', 'retry', 'uploading', 'checking').length) {
                    event.preventDefault();
                }
            });
            box.hidden = false;
        }
    };

    /** In the file manager: the plain form goes away, and the list of the page is read again when files have arrived */
    function inFileManager(uploads) {
        var section = uploads.box.closest('[data-expmatrix-add]');
        if (!section) {
            return;
        }
        Array.prototype.forEach.call(section.querySelectorAll('[data-expmatrix-plain]'), function (node) {
            node.hidden = true;
        });
        uploads.box.addEventListener('expmatrix:arrived', function () {
            fetch(window.location.href, {credentials: 'same-origin'}).then(function (response) {
                return response.ok ? response.text() : '';
            }).then(function (html) {
                var fresh = html ? new DOMParser().parseFromString(html, 'text/html').getElementById('expmatrix-list') : null;
                var old = document.getElementById('expmatrix-list');
                if (fresh && old) {
                    old.replaceWith(document.importNode(fresh, true));
                }
            }).catch(function () {
                return null;            // the files are there; only the list is the old one
            });
        });
    }

    function begin() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-expmatrix-uploads]'), function (box) {
            if (!box.expMatrixUploads) {
                box.expMatrixUploads = new Uploads(box);
                box.expMatrixUploads.begin();
                inFileManager(box.expMatrixUploads);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', begin);
    } else {
        begin();
    }
}());
