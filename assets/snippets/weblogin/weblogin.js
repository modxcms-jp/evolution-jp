// WebLogin スニペットのフォームの操作（weblogin.inc.php が読む）。
// ログインとパスワードの再発行のフォーム（既定のテンプレート、またはチャンクの onclick など）が、これらの関数を名前で呼ぶ。
// 1 ページに WebLogin が複数あるときは、操作した側のフォームに効かせる（onclick などから呼ばれるので、操作した要素は window.event で分かる）。
function webLoginEventTarget() {
    var target = window.event && window.event.target;
    return target && target.closest ? target : null;
}

function webLoginShowForm(i) {
    var target = webLoginEventTarget();
    var logins = document.querySelectorAll('[id="WebLoginLayer0"]');
    var reminders = document.querySelectorAll('[id="WebLoginLayer2"]');
    var n = 0;
    for (var k = 0; target && k < logins.length; k++) {
        if (logins[k].contains(target) || (reminders[k] && reminders[k].contains(target))) {
            n = k;
        }
    }
    var a = logins[n];
    var b = reminders[n];
    if (!a || !b || (i != 1 && i != 2)) {
        return;
    }
    a.style.display = i == 1 ? 'block' : 'none';
    b.style.display = i == 1 ? 'none' : 'block';
    var reminder = b.querySelector('form[name="loginreminder"]') || document.forms['loginreminder'];
    reminder.txtpwdrem.value = i == 1 ? 0 : 1;
}

function webLoginCheckRemember() {
    var target = webLoginEventTarget();
    var form = (target && target.closest('form')) || document.forms['loginfrm'];
    form.rememberme.value = form.rememberme.value == 1 ? 0 : 1;
}

function webLoginEnter(nextfield, event) {
    // フォームが複数あると、チャンクの document.loginfrm.password は undefined になる。そのときはブラウザの動きに任せる
    if (nextfield && event && event.keyCode == 13) {
        if (nextfield.name == 'cmdweblogin') {
            nextfield.form.submit();
            return false;
        }
        nextfield.focus();
        return false;
    }
    return true;
}
