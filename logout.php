<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) audit('logout', current_user()['email']);
logout_user();
redirect('login.php');
