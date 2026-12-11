<?php
// views/M3_SupplierPurchasing/po_create.php
declare(strict_types=1);
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../api/security_helper.php';

// 1. Check if they are logged in
if (empty($_SESSION['user_id'])) {
    header('Location: /SQA_Prism/index.php');
    exit;
}

// 2. Check if they are Admin. If they are a Technician, it logs the attempt and blocks them.
require_admin($link);

// 3. If they are Admin, they are allowed here.
// You can either redirect them to the main purchasing page OR build a dedicated Create PO form here.
// For now, let's redirect to the main page with the tab open.
header('Location: purchasing.php?tab=orders&action=create');
exit;