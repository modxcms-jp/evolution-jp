<?php
if (getv('quickmanager') !== 'logout') {
    return;
}
// Redirect to document id
if ($this->logout != 'manager') {
    evo()->sendRedirect(
        evo()->makeUrl(get_intvar('logoutid'), '', '', 'full'),
        0,
        'REDIRECT_HEADER',
        'HTTP/1.1 301 Moved Permanently'
    );
}
