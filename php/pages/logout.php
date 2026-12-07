<?php
declare(strict_types=1);

if (is_post() && !empty($_COOKIE['auth_token']) && verify_post_csrf()) {
    api_request('POST', '/api/logout', [], true, 4);
}
clear_auth_cookies();
set_flash('You have been signed out.', 'success');
redirect('/login');
