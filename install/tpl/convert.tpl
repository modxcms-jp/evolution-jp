<form id="install" action="[+site_url+]install/" method="POST">
    <div>
        <input type="hidden" name="action" value="install" />
        <input type="hidden" name="options_selected" value="1" />
        <input type="hidden" name="prev_action" value="convert" />
    </div>
    <h2>[+title+]</h2>
    <p>[+intro+]</p>

    <p>
        <progress id="conv-bar" class="conv-bar" max="100" value="0"></progress>
        <span id="conv-percent" aria-live="polite">0%</span>
    </p>
    <p id="conv-current" aria-live="polite"></p>
    <p id="conv-inner" hidden>
        <progress id="conv-inner-bar" class="conv-bar conv-inner-bar" max="100" value="0"></progress>
        <span id="conv-inner-text"></span>
    </p>
    <p id="conv-note"></p>

    <div id="conv-failed" hidden>
        <h3><span class="notok">[+failed_title+]</span></h3>
        <p id="conv-failed-message"></p>
        <p id="conv-failed-table-row" hidden>[+failed_table+] <span class="mono" id="conv-failed-table"></span></p>
        <p id="conv-failed-error-row" hidden>[+failed_error+]<br><span class="mono" id="conv-failed-error"></span></p>
        <p id="conv-failed-hint"></p>
        <p id="conv-login-row" hidden><a href="[+manager_url+]" target="_blank" rel="noopener">[+login_link+]</a></p>
    </div>

    <h3>[+done_heading+]</h3>
    <ul id="conv-done"></ul>
    <h3>[+remaining_heading+]</h3>
    <ul id="conv-remaining"></ul>

    <p class="buttonlinks">
        <a href="javascript:void(0);" class="next" id="conv-retry" title="[+retry+]" hidden><span>[+retry+]</span></a>
    </p>
</form>

<style>
    .conv-bar { width: 70%; max-width: 480px; height: 1.2em; vertical-align: middle; }
    .conv-inner-bar { width: 40%; height: .9em; }
    .buttonlinks a[hidden] { display: none; }
    #conv-done, #conv-remaining { margin: 0 0 1em 1.5em; padding: 0; }
</style>

<script>
    (function () {
        var data = [+data+];
        var labels = data.labels;
        var form = document.getElementById('install');
        var entry = 'convert.innodb.php';
        var queue = data.tables.slice();
        var total = 0;
        var doneBytes = 0;
        var done = [];
        var current = null;
        var pollTimer = null;
        var polling = false;
        var stopped = false;

        queue.forEach(function (t) { total += t.bytes; });

        function el(id) { return document.getElementById(id); }
        function sleep(ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); }
        function format(text) {
            var args = Array.prototype.slice.call(arguments, 1);
            return text.replace(/%%|%[sd]/g, function (m) { return m === '%%' ? '%' : String(args.shift()); });
        }

        function fillList(id, items) {
            var ul = el(id);
            ul.textContent = '';
            items.forEach(function (text) {
                var li = document.createElement('li');
                li.textContent = text;
                ul.appendChild(li);
            });
        }

        function render() {
            var percent = total > 0 ? Math.floor(doneBytes / total * 100) : 100;
            el('conv-bar').value = percent;
            el('conv-percent').textContent = percent + '%';
            el('conv-current').textContent = current ? format(labels.current, current.name) : '';
            fillList('conv-done', done.map(function (d) {
                return d.name + (d.seconds ? ' (' + format(labels.seconds, d.seconds) + ')' : '');
            }));
            fillList('conv-remaining', queue.filter(function (t) { return t !== current; }).map(function (t) { return t.name; }));
        }

        function showInner(progress) {
            var box = el('conv-inner');
            if (progress && progress.percent !== null && progress.percent !== undefined) {
                box.hidden = false;
                el('conv-inner-bar').value = progress.percent;
                el('conv-inner-text').textContent = format(labels.tableProgress, progress.percent);
                return;
            }
            box.hidden = true;
            // 表の中の進みを読めない理由（読めるが、まだ見積もりが出ていないときは空）
            if (progress && progress.unavailable_reason) {
                el('conv-note').textContent = progress.unavailable_reason;
            }
        }

        // 応答を 3 つに分ける。json: JSON の応答（失敗の応答も含む） / auth: 未ログイン（HTML）・権限なし（403） / lost: 時間切れや接続断
        function request(url, options) {
            options = options || {};
            options.credentials = 'same-origin';
            return fetch(url, options).then(function (response) {
                var type = response.headers.get('Content-Type') || '';
                if (type.indexOf('application/json') !== -1) {
                    return response.json().then(function (body) {
                        return { kind: 'json', status: response.status, body: body };
                    }, function () { return { kind: 'lost' }; });
                }
                if (response.status === 403) {
                    return { kind: 'auth', forbidden: true };
                }
                if (response.status === 200) {
                    return { kind: 'auth', forbidden: false };
                }
                return { kind: 'lost' };
            }, function () { return { kind: 'lost' }; });
        }

        function readStatus() {
            return request(entry + '?op=status');
        }

        function stopWithError(message, info) {
            stopped = true;
            clearInterval(pollTimer);
            el('conv-failed').hidden = false;
            el('conv-failed-message').textContent = message || '';
            if (info && info.table) {
                el('conv-failed-table-row').hidden = false;
                el('conv-failed-table').textContent = info.table;
            }
            if (info && info.error) {
                el('conv-failed-error-row').hidden = false;
                el('conv-failed-error').textContent = info.error;
            }
            if (info && info.hint) {
                el('conv-failed-hint').textContent = info.hint;
            }
            if (info && info.login) {
                el('conv-login-row').hidden = false;
            }
            el('conv-retry').hidden = false;
            el('conv-inner').hidden = true;
            el('conv-note').textContent = '';
            current = null;
            render();
        }

        function stopAuth(result) {
            stopWithError(result.forbidden ? labels.authForbidden : labels.authLogin, { login: !result.forbidden });
        }

        function poll() {
            if (polling || stopped) {
                return;
            }
            polling = true;
            readStatus().then(function (result) {
                polling = false;
                if (stopped) {
                    return;
                }
                if (result.kind === 'auth') {
                    stopAuth(result);
                } else if (result.kind === 'json' && result.body.table_progress) {
                    showInner(result.body.converting ? result.body.table_progress : null);
                }
            });
        }

        // 変換の応答が返らないとき（時間切れ・接続断・busy）は、status で、その表が InnoDB になるまで待つ。
        // 変換が動いていないのに残っているときは、3 回まで送り直す
        async function waitForTable(table, note) {
            var idle = 0;
            el('conv-note').textContent = note;
            while (!stopped) {
                await sleep(2000);
                var result = await readStatus();
                if (result.kind === 'auth') {
                    stopAuth(result);
                    return 'stopped';
                }
                if (result.kind !== 'json' || !result.body.remaining) {
                    continue;
                }
                var names = result.body.remaining.map(function (t) { return t.name; });
                if (names.indexOf(table.name) === -1) {
                    return 'converted';
                }
                if (result.body.converting) {
                    idle = 0;
                } else if (++idle >= 3) {
                    return 'retry';
                }
            }
            return 'stopped';
        }

        async function convertOne(table) {
            var attempts = 0;
            while (!stopped) {
                var body = new URLSearchParams();
                body.set('op', 'convert');
                body.set('table', table.name);
                var result = await request(entry, { method: 'POST', body: body });
                var outcome = null;
                if (result.kind === 'auth') {
                    stopAuth(result);
                    return null;
                }
                if (result.kind === 'json') {
                    var data = result.body;
                    if (data.status === 'converted') {
                        return { name: table.name, seconds: data.already ? 0 : data.seconds };
                    }
                    if (data.status === 'busy') {
                        outcome = await waitForTable(table, labels.waitingBusy);
                    } else {
                        stopWithError('', {
                            table: data.table || table.name,
                            error: data.error,
                            hint: data.hint
                        });
                        return null;
                    }
                } else {
                    outcome = await waitForTable(table, labels.waitingResponse);
                }
                if (outcome === 'converted') {
                    return { name: table.name, seconds: 0 };
                }
                if (outcome === 'stopped') {
                    return null;
                }
                if (++attempts >= 3) {
                    stopWithError(labels.unexpected, { table: table.name });
                    return null;
                }
            }
            return null;
        }

        async function run() {
            if (data.unreadable) {
                stopWithError(labels.unexpected, {});
                return;
            }
            render();
            pollTimer = setInterval(poll, 1500);
            while (queue.length && !stopped) {
                current = queue[0];
                render();
                var result = await convertOne(current);
                if (!result) {
                    return;
                }
                doneBytes += current.bytes;
                done.push(result);
                queue.shift();
                current = null;
                showInner(null);
                el('conv-note').textContent = '';
                render();
            }
            clearInterval(pollTimer);
            el('conv-note').textContent = labels.finished;
            el('conv-current').textContent = '';
            form.submit();
        }

        el('conv-retry').addEventListener('click', function () {
            form.querySelector('input[name=action]').value = 'convert';
            form.submit();
        });

        run();
    }());
</script>
