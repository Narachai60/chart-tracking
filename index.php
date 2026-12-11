<?php
// index.php - หน้าแรก (redirect to dashboard หรือแสดง summary)
require_once 'config/database.php';
requireLogin();
header('Location: dashboard.php');
exit;
