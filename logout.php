<?php
require_once __DIR__ . '/auth.php';
logout_user();
session_start();
set_flash('info', 'You have been signed out.');
redirect('login.php');
