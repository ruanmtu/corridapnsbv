<?php
require dirname(__DIR__) . '/app/bootstrap.php';
unset($_SESSION['staff_id']);
session_regenerate_id(true);
redirect('admin/login.php');
