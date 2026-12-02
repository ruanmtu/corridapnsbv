<?php
require __DIR__ . '/app/bootstrap.php';
unset($_SESSION['participante_id']);
session_regenerate_id(true);
redirect('index.php');
