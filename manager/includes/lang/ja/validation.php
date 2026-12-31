<?php

// EvoInputRule（manager/includes/input_rule.class.inc.php）の判定に合わないときの文。1 つ目の %s は欄の見出し
return [
    "email" => '「%s」には、メールアドレスを 1 つだけ入力してください',
    "int_min" => '「%s」には、%d 以上の整数を半角数字で入力してください',
    "int_range" => '「%s」には、%d から %d までの整数を半角数字で入力してください',
    "manager_url_name" => '「%s」には、英小文字・数字・「-」「_」だけの名前を入力してください。assets・install・temp・api・content と、サイトのルートにあるフォルダー・ファイルの名前は使えません',
    "megabytes" => '「%s」には、32 のような半角の数字を入力してください',
    "permission" => '「%s」には、0644 のような 8 進数のパーミッションを入力してください',
    "site_url" => '「%s」には、https://example.com/ のような URL を入力してください',
];
