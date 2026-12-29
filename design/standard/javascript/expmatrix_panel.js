/**
 * The file manager in the edit form of the datatype (expmatrix/panel.tpl). It asks expmatrix/panel, which knows the policies,
 * the form token and the write lock; nothing here signs or holds a key. An upload sends the file to the site itself.
 */
(function () {
    'use strict';

    function encode(text) {
        var bytes = new TextEncoder().encode(text);
        var binary = '';
        bytes.forEach(function (byte) {
            binary += String.fromCharCode(byte);
        });
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function element(name, className, text) {
        var node = document.createElement(name);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        if (name === 'button') {
            node.type = 'button';
        }
        return node;
    }

    function icon(name) {
        var node = element('span', 'a4-icon a4-bi-' + name);
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    /** The folder as the server takes it: no slash in front, one at the end, '' for the bucket */
    function folderName(text) {
        var name = text.trim().replace(/\/{2,}/g, '/').replace(/^\//, '');
        return name === '' || name.slice(-1) === '/' ? name : name + '/';
    }

    function parentOf(key) {
        return key.replace(/[^/]*\/?$/, '');
    }

    function Panel(box) {
        this.box = box;
        this.form = box.closest('form');
        this.pathField = document.getElementById(box.getAttribute('data-path-field'));
        this.folder = box.getAttribute('data-start');
        this.back = [];
        this.search = '';
        this.next = '';
        this.selected = null;
        this.request = 0;
        this.mayUpload = !!this.part('uploads');
        this.mayManage = box.getAttribute('data-may-manage') === '1';
        this.writeReason = '';
    }

    Panel.prototype = {
        part: function (name) {
            return this.box.querySelector('[data-part="' + name + '"]');
        },

        button: function (name) {
            return this.box.querySelector('[data-do="' + name + '"]');
        },

        text: function (name, values) {
            return (this.box.getAttribute('data-text-' + name) || '').replace(/%([a-z]+)/g, function (all, key) {
                return values && values[key] !== undefined ? values[key] : all;
            });
        },

        say: function (text, bad, list) {
            var box = this.part('message');
            box.textContent = '';
            box.hidden = !text;
            box.className = 'a4-notice ' + (bad ? 'is-bad' : 'is-ok');
            if (text) {
                box.appendChild(element('p', '', text));
            }
            if (list && list.length) {
                var items = element('ul');
                list.forEach(function (line) {
                    items.appendChild(element('li', '', line));
                });
                box.appendChild(items);
            }
        },

        // ---- the server

        answer: function (response) {
            var panel = this;
            return response.json().catch(function () {
                throw new Error(panel.text('refused'));
            }).then(function (data) {
                if (!data || data.error || !response.ok) {
                    throw new Error(data && data.error ? data.error : panel.text('refused'));
                }
                return data;
            });
        },

        ask: function (action, parameters) {
            var url = this.box.getAttribute('data-url') + '/' + action;
            Object.keys(parameters).forEach(function (name) {
                if (parameters[name] !== '') {
                    url += '/(' + name + ')/' + (name === 'next' ? parameters[name] : encode(parameters[name]));
                }
            });
            return fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(this.answer.bind(this));
        },

        token: function () {
            if (this.freshToken) {
                return this.freshToken;
            }
            var input = this.form ? this.form.querySelector('input[name="ezxform_token"]') : null;
            return input ? input.value : '';
        },

        change: function (action, values) {
            var panel = this;
            var send = function () {
                var body = new URLSearchParams();
                Object.keys(values).forEach(function (name) {
                    body.append(name, values[name]);
                });
                body.append('ezxform_token', panel.token());
                return fetch(panel.box.getAttribute('data-url') + '/' + action, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: body});
            };
            return send().then(function (response) {
                // refused before anything was done: the page has the token of an earlier session. Once more with the one of now
                if (response.status !== 401 && response.status !== 403) {
                    return response;
                }
                return panel.ask('token', {}).then(function (data) {
                    if (!data.token || data.token === panel.token()) {
                        return response;
                    }
                    panel.freshToken = data.token;
                    return send();
                }, function () {
                    return response;
                });
            }).then(this.answer.bind(this));
        },

        /** All files in and below a folder, 1000 at most */
        tree: function (folder) {
            var panel = this;
            return this.ask('tree', {folder: folder}).then(function (data) {
                if (data.next) {
                    throw new Error(panel.text('toomany'));
                }
                return data.keys;
            });
        },

        // ---- the list

        show: function (folder, search, more) {
            var panel = this;
            var request = ++this.request;
            var rows = this.part('rows');
            var focused = rows.contains(document.activeElement);
            this.box.setAttribute('aria-busy', 'true');
            this.button('refresh').disabled = true;
            if (!more) {
                rows.textContent = '';
                rows.appendChild(element('li', 'a4-meta', this.text('loading')));
            }
            return this.ask('list', {folder: folder, search: search, next: more ? this.next : ''}).then(function (data) {
                if (request !== panel.request) {
                    return;
                }
                panel.folder = data.folder;
                panel.search = search;
                panel.next = data.next;
                panel.writeReason = data.write_reason;
                if (!more) {
                    rows.textContent = '';
                    panel.select(null);
                }
                data.folders.forEach(function (row) {
                    rows.appendChild(panel.row({folder: true, name: row.name, key: row.key}));
                });
                data.files.forEach(function (row) {
                    rows.appendChild(panel.row(row));
                });
                if (!rows.children.length) {
                    rows.appendChild(element('li', 'a4-meta', panel.text(search ? 'nothing' : 'empty')));
                }
                panel.part('found').hidden = !search;
                panel.part('found').textContent = search ? panel.text('found', {found: rows.querySelectorAll('button[aria-pressed]').length, looked: data.looked}) : '';
                panel.button('next').hidden = !data.next;
                panel.part('folder').value = data.folder;
                panel.crumbs();
                panel.uploadState();
                if (focused && rows.querySelector('button')) {
                    rows.querySelector('button').focus();
                }
            }).catch(function (error) {
                if (request === panel.request) {
                    if (!more) {
                        rows.textContent = '';
                    }
                    panel.say(error.message, true);
                    // still in the folder of before, for uploads too
                    panel.part('folder').value = panel.folder;
                    panel.typed();
                }
            }).then(function () {
                if (request === panel.request) {
                    panel.box.removeAttribute('aria-busy');
                    panel.button('refresh').disabled = false;
                }
            });
        },

        go: function (folder) {
            var panel = this;
            var from = this.folder;
            var moves = folder !== from || this.search;
            this.part('search').value = '';
            this.say('');
            return this.show(folder, '').then(function () {
                if (moves && panel.folder === folder) {
                    panel.back.push(from);
                    panel.button('back').disabled = false;
                }
            });
        },

        /** The folder that is typed counts at once, also without "Go there": files dropped now go into it */
        typed: function () {
            var uploads = this.box.querySelector('[data-expmatrix-uploads]');
            if (uploads) {
                uploads.setAttribute('data-folder', folderName(this.part('folder').value));
            }
        },

        reload: function () {
            return this.show(this.folder, this.search);
        },

        crumbs: function () {
            var panel = this;
            var list = this.part('crumbs');
            var path = '';
            list.textContent = '';
            [''].concat(this.folder.split('/').filter(Boolean)).forEach(function (name, index, all) {
                path += name ? name + '/' : '';
                var target = path;
                var item = element('li');
                var node = element(index === all.length - 1 ? 'span' : 'button', index === all.length - 1 ? '' : 'a4-link-button', name || panel.text('bucket'));
                node.dir = 'auto';
                if (index === all.length - 1) {
                    node.setAttribute('aria-current', 'page');
                } else {
                    node.addEventListener('click', function () {
                        panel.go(target);
                    });
                }
                item.appendChild(node);
                list.appendChild(item);
            });
        },

        row: function (file) {
            var panel = this;
            var item = element('li');
            var name = element('button', 'a4-expmatrix-row');
            name.title = file.name;
            name.appendChild(icon(file.folder ? 'folder' : 'file-earmark'));
            var label = element('span', '', file.name);
            label.dir = 'auto';
            name.appendChild(label);
            item.appendChild(name);
            if (!file.folder) {
                name.setAttribute('aria-pressed', 'false');
                var size = element('span', 'a4-meta a4-nowrap', file.size);
                size.title = file.modified;
                item.appendChild(size);
            }
            var more = element('button', 'a4-icon-btn');
            more.appendChild(icon('three-dots'));
            more.setAttribute('aria-haspopup', 'menu');
            more.setAttribute('aria-label', this.text('more', {name: file.name}));
            more.title = more.getAttribute('aria-label');
            item.appendChild(more);
            name.addEventListener('click', function () {
                if (file.folder) {
                    panel.go(file.key);
                } else {
                    panel.select(file, item);
                }
            });
            name.addEventListener('dblclick', function () {
                if (!file.folder) {
                    panel.use(file);
                }
            });
            more.addEventListener('click', function () {
                var place = more.getBoundingClientRect();
                panel.menu(file, more, place.right, place.bottom);
            });
            item.addEventListener('contextmenu', function (event) {
                event.preventDefault();
                panel.menu(file, name, event.clientX, event.clientY);
            });
            return item;
        },

        /** What can be done with a file or a folder: [name of the text, icon, function, danger] */
        actions: function (file) {
            var panel = this;
            var list = [];
            var write = this.writeReason === '' && this.mayUpload;
            var manage = this.writeReason === '' && this.mayManage;
            if (file.folder) {
                list.push(['open', 'folder', function () { panel.go(file.key); }]);
            } else {
                list.push(['use', 'check-lg', function () { panel.use(file); }]);
                list.push(['download', 'download', function () { window.open(panel.box.getAttribute('data-open') + '/' + file.id, '_blank', 'noopener'); }]);
            }
            list.push(['copypath', 'clipboard-check', function () { panel.copy(file.key, 'copied'); }]);
            if (!file.folder) {
                list.push(['copylink', 'link-45deg', function () { panel.copyLink(file); }]);
            }
            if (manage) {
                list.push(['rename', 'pencil', function () { panel.askTarget('rename', file); }]);
            }
            if (write) {
                list.push(['copy', 'files', function () { panel.askTarget('copy', file); }]);
            }
            if (manage) {
                list.push(['move', 'arrows-move', function () { panel.askTarget('move', file); }]);
                list.push(['delete', 'trash', function () { panel.askDelete(file); }, true]);
            }
            return list;
        },

        select: function (file, item) {
            var panel = this;
            var card = this.part('selected');
            Array.prototype.forEach.call(this.part('rows').children, function (row) {
                row.classList.toggle('is-selected', row === item);
                var name = row.querySelector('button[aria-pressed]');
                if (name) {
                    name.setAttribute('aria-pressed', row === item ? 'true' : 'false');
                }
            });
            this.selected = file;
            card.hidden = !file;
            if (!file) {
                return;
            }
            this.part('name').textContent = file.name;
            var box = this.part('actions');
            box.textContent = '';
            this.actions(file).forEach(function (action, index) {
                var button = element('button', 'a4-btn a4-btn-small' + (index === 0 ? ' a4-btn-primary' : '') + (action[3] ? ' a4-btn-outline-danger' : ''));
                button.appendChild(icon(action[1]));
                button.appendChild(document.createTextNode(panel.text(action[0])));
                button.addEventListener('click', action[2]);
                box.appendChild(button);
            });
        },

        use: function (file) {
            this.setPath(this.pathField, file.key);
            this.say(this.text('chosen', {name: file.name}));
        },

        setPath: function (field, key) {
            field.value = key;
            ['input', 'change'].forEach(function (name) {
                field.dispatchEvent(new Event(name, {bubbles: true}));
            });
        },

        /** A renamed or deleted file: the fields of this form that name it follow */
        follow: function (old, now) {
            var panel = this;
            Array.prototype.forEach.call(document.querySelectorAll('[data-expmatrix-path]'), function (field) {
                if (field.value.trim() === old) {
                    panel.setPath(field, now);
                }
            });
        },

        copy: function (what, done) {
            var panel = this;
            if (navigator.clipboard) {
                navigator.clipboard.writeText(what).then(function () {
                    panel.say(panel.text(done));
                }, function () {
                    panel.say(what);
                });
            } else {
                this.say(what);
            }
        },

        /** An address that never ends: of the bucket when its links are public, else the one of the content that has the file */
        copyLink: function (file) {
            var link = file.link || (file.key === this.box.getAttribute('data-link-of').trim() ? this.box.getAttribute('data-link') : '');
            if (link) {
                this.copy(link, 'linkcopied');
            } else {
                this.say(this.text('nolink'), true);
            }
        },

        // ---- the menu of a row

        menu: function (file, opener, x, y) {
            var panel = this;
            var menu = this.part('menu');
            this.closeMenu();
            menu.textContent = '';
            this.actions(file).forEach(function (action) {
                var button = element('button', action[3] ? 'is-bad' : '');
                button.setAttribute('role', 'menuitem');
                button.tabIndex = -1;
                button.appendChild(icon(action[1]));
                button.appendChild(document.createTextNode(panel.text(action[0])));
                button.addEventListener('click', function () {
                    panel.closeMenu(true);
                    action[2]();
                });
                menu.appendChild(button);
            });
            menu.hidden = false;
            menu.style.setProperty('--a4-expmatrix-x', Math.max(8, Math.min(x, document.documentElement.clientWidth - menu.offsetWidth - 8)) + 'px');
            menu.style.setProperty('--a4-expmatrix-y', Math.max(8, Math.min(y, window.innerHeight - menu.offsetHeight - 8)) + 'px');
            this.opener = opener;
            menu.firstChild.focus({preventScroll: true});
        },

        /** focus: back to the button in any case; without it only when the focus would be lost with the menu, as after scrolling */
        closeMenu: function (focus) {
            var menu = this.part('menu');
            if (!menu.hidden) {
                focus = focus || menu.contains(document.activeElement);
                menu.hidden = true;
                if (focus && this.opener && document.contains(this.opener)) {
                    this.opener.focus({preventScroll: true});
                }
            }
        },

        menuKey: function (event) {
            var items = Array.prototype.slice.call(this.part('menu').children);
            var at = items.indexOf(document.activeElement);
            var to = {ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: items.length - 1}[event.key];
            if (to !== undefined) {
                event.preventDefault();
                items[(to + items.length) % items.length].focus();
            } else if (event.key === 'Escape' || event.key === 'Tab') {
                event.preventDefault();
                event.stopPropagation();
                this.closeMenu(true);
            }
        },

        // ---- the dialog

        /** settings: title, confirm, danger, text, target, newname, repoint, used (undefined: not shown), run (returns a promise) */
        dialog: function (settings) {
            var panel = this;
            var dialog = this.box.querySelector('dialog');
            ['target', 'newname'].forEach(function (name) {
                panel.part(name).parentNode.hidden = settings[name] === undefined;
                panel.part(name).value = settings[name] || '';
            });
            ['repoint', 'used'].forEach(function (name) {
                panel.part(name).parentNode.hidden = settings[name] === undefined;
                panel.part(name).checked = !!settings[name];
            });
            this.part('title').textContent = settings.title;
            this.part('text').textContent = settings.text || '';
            this.part('text').hidden = !settings.text;
            this.part('problem').hidden = true;
            var confirm = this.button('confirm');
            confirm.textContent = settings.confirm;
            confirm.className = 'a4-btn ' + (settings.danger ? 'a4-btn-danger' : 'a4-btn-primary');
            confirm.disabled = false;
            this.run = settings.run;
            if (!dialog.open) {
                dialog.showModal();
            }
            var first = settings.newname !== undefined ? this.part('newname') : this.button(settings.danger ? 'cancel' : 'confirm');
            first.focus();
            if (settings.newname) {
                var dot = settings.newname.lastIndexOf('.');
                first.setSelectionRange(0, dot > 0 ? dot : settings.newname.length);
            }
        },

        confirm: function () {
            var panel = this;
            var button = this.button('confirm');
            if (button.disabled || !this.run) {
                return;
            }
            button.disabled = true;
            this.part('problem').hidden = true;
            this.run().then(function () {
                panel.box.querySelector('dialog').close();
            }, function (error) {
                panel.part('problem').textContent = error.message;
                panel.part('problem').hidden = false;
            }).then(function () {
                button.disabled = false;
            });
        },

        askFolder: function () {
            var panel = this;
            this.dialog({title: this.text('newfolder'), confirm: this.text('make'), target: this.folder, newname: '', run: function () {
                return panel.change('folder', {folder: folderName(panel.part('target').value), name: panel.part('newname').value}).then(function () {
                    return panel.reload();
                }).then(function () {
                    panel.say(panel.text('made'));
                });
            }});
        },

        usedBy: function (file) {
            if (!file.known) {
                return this.text('unknown');
            }
            return file.count ? this.text('usedby', {names: file.objects.concat(file.hidden ? [this.text('hiddencontent')] : []).join(', ')}) : '';
        },

        askTarget: function (action, file) {
            var panel = this;
            var parent = parentOf(file.key);
            var name = file.key.slice(parent.length).replace(/\/$/, '');
            var look = file.folder || action === 'copy' ? Promise.resolve(null) : this.ask('file', {file: file.key});
            this.say('');
            return look.then(function (about) {
                panel.dialog({
                    title: panel.text(action) + ': ' + name,
                    confirm: panel.text(action),
                    text: about ? panel.usedBy(about) : '',
                    target: action === 'rename' ? undefined : parent,
                    newname: name,
                    repoint: action !== 'copy' && (file.folder || (about && about.count && about.may_edit)) ? true : undefined,
                    run: function () {
                        var target = (action === 'rename' ? parent : folderName(panel.part('target').value)) + panel.part('newname').value.trim();
                        var repoint = !panel.part('repoint').parentNode.hidden && panel.part('repoint').checked;
                        return file.folder ? panel.wholeFolder(action, file.key, target + '/', repoint) : panel.oneFile(action, file.key, target, repoint).then(function (stays) {
                            return panel.reload().then(function () {
                                panel.say(target + (stays ? '. ' + panel.text('oldstays') : ''));
                            });
                        });
                    }
                });
            }).catch(function (error) {
                panel.say(error.message, true);
            });
        },

        /** @return a promise of whether the old file is still there though it should not */
        oneFile: function (action, key, target, repoint) {
            var panel = this;
            if (action === 'copy') {
                return this.change('copy', {key: key, 'new': target}).then(function () {
                    return false;
                });
            }
            return this.change('rename', {key: key, 'new': target, repoint: repoint ? '1' : ''}).then(function (done) {
                panel.follow(key, target);
                return !done.deleted;
            });
        },

        /** File after file, so that each is checked and a stop in the middle loses nothing */
        wholeFolder: function (action, folder, target, repoint) {
            var panel = this;
            if (target === '/' || target.indexOf(folder) === 0) {
                return Promise.reject(new Error(this.text('inside')));
            }
            return this.tree(folder).then(function (keys) {
                var start = keys.length ? Promise.resolve() : panel.change('folder', {folder: parentOf(target), name: target.slice(parentOf(target).length, -1)});
                return start.then(function () {
                    return panel.each(keys, function (key) {
                        return panel.oneFile(action, key, target + key.slice(folder.length), repoint).then(function (stays) {
                            if (stays) {
                                throw new Error(panel.text('oldstays'));
                            }
                        });
                    });
                }).then(function (problems) {
                    return panel.finish(keys, problems, action !== 'copy' && !keys.length);
                });
            });
        },

        each: function (keys, work) {
            var panel = this;
            var problems = [];
            var done = 0;
            return keys.reduce(function (before, key) {
                return before.then(function () {
                    return work(key).catch(function (error) {
                        problems.push(key + ': ' + error.message);
                    });
                }).then(function () {
                    panel.part('problem').hidden = false;
                    panel.part('problem').textContent = panel.text('done', {done: ++done, all: keys.length});
                });
            }, Promise.resolve()).then(function () {
                panel.part('problem').hidden = true;
                return problems;
            });
        },

        finish: function (keys, problems, emptyStays) {
            var panel = this;
            return this.reload().then(function () {
                panel.say(panel.text('done', {done: keys.length - problems.length, all: keys.length}) + (emptyStays ? ' ' + panel.text('emptystays') : ''), problems.length > 0, problems);
            });
        },

        askDelete: function (file) {
            var panel = this;
            this.say('');
            var look = file.folder ? this.tree(file.key) : this.ask('file', {file: file.key});
            return look.then(function (about) {
                if (!file.folder && about.delete_reason) {
                    throw new Error(about.delete_reason);
                }
                if (file.folder && !about.length) {
                    throw new Error(panel.text('emptystays'));
                }
                var used = !file.folder && (about.count > 0 || !about.known);
                panel.dialog({
                    title: panel.text('delete') + ': ' + file.name,
                    confirm: panel.text('delete'),
                    danger: true,
                    text: file.folder ? panel.text('askfolder', {n: about.length, name: file.name}) : panel.text('askfile', {name: file.name}) + (used ? ' ' + panel.usedBy(about) : ''),
                    used: used ? false : undefined,
                    run: function () {
                        if (file.folder) {
                            return panel.each(about, function (key) {
                                return panel.change('delete', {key: key, used: ''}).then(function () {
                                    panel.follow(key, '');
                                });
                            }).then(function (problems) {
                                return panel.finish(about, problems, false);
                            });
                        }
                        return panel.change('delete', {key: file.key, used: used && panel.part('used').checked ? '1' : ''}).then(function () {
                            panel.follow(file.key, '');
                            return panel.finish([file.key], [], false);
                        });
                    }
                });
            }).catch(function (error) {
                panel.say(error.message, true);
            });
        },

        // ---- uploads

        /** The queue sends into the folder that is shown; where nothing may be written, the reason stands there instead */
        uploadState: function () {
            if (!this.mayUpload) {
                return;
            }
            var uploads = this.box.querySelector('[data-expmatrix-uploads]');
            uploads.setAttribute('data-folder', this.folder);
            uploads.querySelector('[data-up="drop"]').hidden = this.writeReason !== '';
            this.part('reason').hidden = this.writeReason === '';
            this.part('reason').firstElementChild.textContent = this.writeReason;
        },

        /** The queue is through. One file: it is the one that is meant */
        arrived: function (keys) {
            var panel = this;
            var typed = folderName(this.part('folder').value);
            (typed === this.folder ? this.reload() : this.go(typed)).then(function () {
                if (keys.length === 1) {
                    panel.use({key: keys[0], name: keys[0].slice(parentOf(keys[0]).length)});
                }
            });
        },

        // ---- start

        start: function () {
            var panel = this;
            var box = this.box;
            var doing = {
                back: function () {
                    var folder = panel.back.pop();
                    panel.button('back').disabled = !panel.back.length;
                    panel.part('search').value = '';
                    panel.show(folder, '');
                },
                home: function () { panel.go(box.getAttribute('data-start')); },
                refresh: function () { panel.reload(); },
                newfolder: function () { panel.askFolder(); },
                search: function () { panel.show(panel.folder, panel.part('search').value.trim()); },
                next: function () { panel.show(panel.folder, panel.search, true); },
                go: function () { panel.go(folderName(panel.part('folder').value)); },
                confirm: function () { panel.confirm(); },
                cancel: function () { box.querySelector('dialog').close(); }
            };
            box.addEventListener('click', function (event) {
                var button = event.target.closest('[data-do]');
                if (button) {
                    event.preventDefault();
                    doing[button.getAttribute('data-do')]();
                }
            });
            // Enter in a field of the panel is for the panel, never for the edit form around it
            var enter = {search: doing.search, folder: doing.go, target: doing.confirm, newname: doing.confirm, repoint: function () {}, used: function () {}};
            box.addEventListener('keydown', function (event) {
                if (panel.part('menu').contains(event.target)) {
                    panel.menuKey(event);
                } else if (event.key === 'Enter' && event.target.matches('input:not([type="file"])')) {
                    event.preventDefault();
                    if (enter[event.target.getAttribute('data-part')]) {
                        enter[event.target.getAttribute('data-part')]();
                    }
                }
            });
            // The fields here are no fields of the content: nothing that watches the edit form is to hear of them
            ['input', 'change'].forEach(function (name) {
                box.addEventListener(name, function (event) {
                    event.stopPropagation();
                    if (event.target === panel.part('folder')) {
                        panel.typed();
                        if (name === 'change' && folderName(event.target.value) !== panel.folder) {
                            doing.go();
                        }
                    }
                });
            });
            document.addEventListener('click', function (event) {
                if (!panel.part('menu').hidden && !panel.part('menu').contains(event.target) && !(panel.opener && panel.opener.contains(event.target))) {
                    panel.closeMenu();
                }
            });
            window.addEventListener('scroll', function (event) {
                if (event.target !== panel.part('menu')) {
                    panel.closeMenu();
                }
            }, true);
            box.addEventListener('expmatrix:arrived', function (event) {
                panel.arrived(event.detail);
            });
            if (box.getAttribute('data-replaces-field') === '1') {
                var plain = document.querySelector('[data-expmatrix-plain="' + box.getAttribute('data-path-field') + '"]');
                if (plain) {
                    plain.hidden = true;
                }
            }
            box.hidden = false;
            this.show(this.folder, '');
        }
    };

    function begin() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-expmatrix-panel]'), function (box) {
            if (box.hidden && box.closest('form') && document.getElementById(box.getAttribute('data-path-field'))) {
                new Panel(box).start();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', begin);
    } else {
        begin();
    }
}());
