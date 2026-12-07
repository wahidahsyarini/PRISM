<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config.php';

$pageRole = basename(__FILE__, '_inventory.php');
$roles = ['admin'=>['shop admin','admin'], 'technician'=>['technician','tech'], 'salesperson'=>['salesperson','sales']];
if (!isset($roles[$pageRole])) { http_response_code(404); exit('Inventory page not found.'); }
function inv_h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function inv_csrf(): string { return $_SESSION['inv_csrf'] ??= bin2hex(random_bytes(32)); }
function inv_flash(string $kind,string $message): void { $_SESSION['inv_flash']=[$kind,$message]; }
function inv_go(): void { header('Location: '.basename(__FILE__)); exit; }
function inv_role_matches(string $role,array $allowed): bool { return in_array(strtolower(trim($role)),$allowed,true); }
function inv_stock_state(int $quantity,int $minimum): array { if($quantity<=0)return ['Out of stock','out']; if($quantity<=$minimum)return ['Low stock','warn']; return ['In stock','good']; }

/* Each role file authenticates against the project's existing prism.users table. */
$action=(string)($_POST['action']??'');
if ($action==='logout') { $_SESSION=[]; session_destroy(); header('Location: ../../index.php'); exit; }

$user=$_SESSION['inventory_user']??null;
if (!$user && !empty($_SESSION['user_id'])) {
    $statement=$link->prepare('SELECT user_id,name,username,role,user_status FROM users WHERE user_id=? LIMIT 1');
    $userId=(int)$_SESSION['user_id'];
    $statement->bind_param('i',$userId);
    $statement->execute();
    $account=$statement->get_result()->fetch_assoc();
    if ($account && strtolower(trim((string)$account['user_status']))==='active') {
        $user=['id'=>(int)$account['user_id'],'name'=>$account['name'],'username'=>$account['username'],'role'=>$account['role']];
    }
}

if (!$user) {
    header('Location: ../../index.php');
    exit;
}

$rolePages=[
    'shop admin'=>'admin_inventory.php',
    'admin'=>'admin_inventory.php',
    'technician'=>'technician_inventory.php',
    'tech'=>'technician_inventory.php',
    'salesperson'=>'salesperson_inventory.php',
    'sales'=>'salesperson_inventory.php'
];
$accountPage=$rolePages[strtolower(trim((string)$user['role']))]??null;
if ($accountPage===null) {
    header('Location: ../../index.php');
    exit;
}
if ($accountPage!==basename(__FILE__)) {
    header('Location: '.$accountPage);
    exit;
}
/* Role-specific actions are handled in this page; all queries use the existing MySQL schema. */
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals(inv_csrf(),(string)($_POST['csrf']??''))) { inv_flash('error','Invalid request token. Refresh and try again.'); inv_go(); }
    $id=(int)($_POST['id']??$_POST['part_id']??0);$quantity=max(0,(int)($_POST['quantity']??0));
    try {
        if ($pageRole==='admin') {
            if ($action==='delete') { $statement=$link->prepare('DELETE FROM parts WHERE parts_id=?');$statement->bind_param('i',$id);$statement->execute();inv_flash('success','Inventory part deleted.');inv_go(); }
            if ($action==='restock') { if($id<1||$quantity<1)throw new RuntimeException('Enter a stock quantity greater than zero.');$link->begin_transaction();$statement=$link->prepare('SELECT sku,parts_name FROM parts WHERE parts_id=? FOR UPDATE');$statement->bind_param('i',$id);$statement->execute();$part=$statement->get_result()->fetch_assoc();if(!$part)throw new RuntimeException('Inventory part was not found.');$statement=$link->prepare('UPDATE parts SET quantity=quantity+? WHERE parts_id=?');$statement->bind_param('ii',$quantity,$id);$statement->execute();$person=(string)$user['name'];$role=(string)$user['role'];$detail='Stock replenished: +'.$quantity.' × '.$part['parts_name'];$reference=(string)$part['sku'];$statement=$link->prepare('INSERT INTO activity_log(user_name,role,action,reference) VALUES(?,?,?,?)');$statement->bind_param('ssss',$person,$role,$detail,$reference);$statement->execute();$link->commit();inv_flash('success',$quantity.' units added to '.$part['parts_name'].'.');inv_go(); }
            if (!in_array($action,['create','update'],true)) throw new RuntimeException('Unsupported inventory action.');
            $sku=strtoupper(trim((string)($_POST['sku']??'')));$name=trim((string)($_POST['name']??''));$categoryChoice=trim((string)($_POST['category']??''));$categories=['Parts','Screen','Battery','Charging','Camera','Speaker','Accessory','Consumables','Tools'];$category=$categoryChoice==='Other'?trim((string)($_POST['category_other']??'')):$categoryChoice;$brand=trim((string)($_POST['brand']??''));$deviceInput=$_POST['devices']??($_POST['device']??[]);$deviceValues=is_array($deviceInput)?array_map(static fn($value)=>trim((string)$value),$deviceInput):array_map('trim',explode(',',(string)$deviceInput));$deviceValues=array_values(array_filter($deviceValues,static fn($value)=>$value!==''));$device=implode(', ',$deviceValues);$qtyInput=trim((string)($_POST['quantity']??''));$minimumInput=trim((string)($_POST['minimum_stock']??''));$priceInput=trim((string)($_POST['price']??''));if($sku===''||$name===''||$brand===''||$device===''||$category===''||$qtyInput===''||$minimumInput===''||$priceInput===''||!preg_match('/^\d+$/',$qtyInput)||!preg_match('/^\d+$/',$minimumInput)||!is_numeric($priceInput)||((float)$priceInput)<0)throw new RuntimeException('Fill in every field before saving.');$qty=(int)$qtyInput;$minimum=(int)$minimumInput;$price=(float)$priceInput;
            if ($sku===''||$name===''||$category==='') throw new RuntimeException('SKU, part name, and category are required.');if($categoryChoice!=='Other'&&!in_array($categoryChoice,$categories,true))throw new RuntimeException('Choose a listed category or select Other.');
            if ($action==='create') {$statement=$link->prepare('INSERT INTO parts(sku,parts_name,parts_brand,parts_category,parts_compatible_device,quantity,minimum_stock,parts_price,parts_status) VALUES(?,?,?,?,?,?,?,?,\'Active\')');$statement->bind_param('sssssiid',$sku,$name,$brand,$category,$device,$qty,$minimum,$price);}
            else {$statement=$link->prepare('UPDATE parts SET sku=?,parts_name=?,parts_brand=?,parts_category=?,parts_compatible_device=?,quantity=?,minimum_stock=?,parts_price=? WHERE parts_id=?');$statement->bind_param('sssssiidi',$sku,$name,$brand,$category,$device,$qty,$minimum,$price,$id);}
            $statement->execute();inv_flash('success',$action==='create'?'Part added to inventory.':'Part updated.');inv_go();
        }
        $allowedAction=$pageRole==='technician'?'use_part':'record_sale';if($action!==$allowedAction||$id<1||$quantity<1)throw new RuntimeException('Choose a part and enter a quantity greater than zero.');
        $link->begin_transaction();$statement=$link->prepare("SELECT sku,parts_name,quantity FROM parts WHERE parts_id=? FOR UPDATE");$statement->bind_param('i',$id);$statement->execute();$part=$statement->get_result()->fetch_assoc();if(!$part||(int)$part['quantity']<$quantity)throw new RuntimeException('This part is unavailable or there is not enough stock.');
        if($pageRole==='technician'){$repairId=(int)($_POST['repair_id']??0);$userId=(int)$user['id'];$statement=$link->prepare("SELECT repair_id FROM repairs WHERE repair_id=? AND user_id=? AND LOWER(repair_status) NOT IN ('completed','collected','cancelled') FOR UPDATE");$statement->bind_param('ii',$repairId,$userId);$statement->execute();if(!$statement->get_result()->fetch_assoc())throw new RuntimeException('Select an open repair assigned to your account.');$statement=$link->prepare('INSERT INTO repair_part(repair_id,parts_id,quantity_used) VALUES(?,?,?)');$statement->bind_param('iii',$repairId,$id,$quantity);$statement->execute();$detail='Used '.$quantity.' × '.$part['parts_name'].' on repair RJ-'.str_pad((string)$repairId,5,'0',STR_PAD_LEFT);}
        else {$customer=trim((string)($_POST['customer']??''));$detail='Sale recorded: '.$quantity.' × '.$part['parts_name'].($customer!==''?' for '.$customer:'');}
        $statement=$link->prepare('UPDATE parts SET quantity=quantity-? WHERE parts_id=? AND quantity>=?');$statement->bind_param('iii',$quantity,$id,$quantity);$statement->execute();if($statement->affected_rows!==1)throw new RuntimeException('Stock changed while you were working. Refresh and retry.');$person=(string)$user['name'];$role=(string)$user['role'];$reference=(string)$part['sku'];$statement=$link->prepare('INSERT INTO activity_log(user_name,role,action,reference) VALUES(?,?,?,?)');$statement->bind_param('ssss',$person,$role,$detail,$reference);$statement->execute();$link->commit();inv_flash('success',$pageRole==='technician'?'Part usage recorded.':'Sale recorded and stock updated.');
    } catch(Throwable $error) { try{$link->rollback();}catch(Throwable $ignored){}$message=$error instanceof mysqli_sql_exception?($error->getCode()===1062?'That SKU already exists.':'Database could not save the change. Check that the prism database is writable and the linked records are valid.'):$error->getMessage();inv_flash('error',$message); }
    inv_go();
}

$search=trim((string)($_GET['q']??''));$categoryFilter=trim((string)($_GET['category']??''));$stockFilter=(string)($_GET['stock']??'');if(!in_array($stockFilter,['in','low','out'],true))$stockFilter='';$categoryOptions=[];$categoryResult=$link->query("SELECT DISTINCT parts_category FROM parts WHERE parts_category IS NOT NULL AND parts_category<>'' ORDER BY parts_category");foreach($categoryResult->fetch_all(MYSQLI_ASSOC) as $categoryRow){$categoryOptions[]=(string)$categoryRow['parts_category'];}$edit=null;
if($pageRole==='admin'&&isset($_GET['edit'])){$id=(int)$_GET['edit'];$statement=$link->prepare('SELECT parts_id,sku,parts_name,parts_brand,parts_category,parts_compatible_device,quantity,minimum_stock,parts_price,parts_status FROM parts WHERE parts_id=?');$statement->bind_param('i',$id);$statement->execute();$edit=$statement->get_result()->fetch_assoc();}
$restockPart=null;if($pageRole==='admin'&&isset($_GET['restock'])){$id=(int)$_GET['restock'];$statement=$link->prepare('SELECT parts_id,sku,parts_name,quantity FROM parts WHERE parts_id=?');$statement->bind_param('i',$id);$statement->execute();$restockPart=$statement->get_result()->fetch_assoc();}
$sql="SELECT parts_id,sku,parts_name,parts_brand,parts_category,parts_compatible_device,quantity,minimum_stock,parts_price,parts_status FROM parts WHERE (? = '' OR (sku LIKE ? OR parts_name LIKE ? OR parts_brand LIKE ? OR parts_category LIKE ? OR parts_compatible_device LIKE ?)) AND (? = '' OR parts_category = ?) AND (? = '' OR (? = 'in' AND quantity > minimum_stock) OR (? = 'low' AND quantity > 0 AND quantity <= minimum_stock) OR (? = 'out' AND quantity = 0)) ORDER BY parts_name";
$like='%'.$search.'%';
$statement=$link->prepare($sql);
$statement->bind_param('ssssssssssss',$search,$like,$like,$like,$like,$like,$categoryFilter,$categoryFilter,$stockFilter,$stockFilter,$stockFilter,$stockFilter);
$statement->execute();
$parts=$statement->get_result();$stats=$link->query('SELECT COUNT(*) total,COALESCE(SUM(quantity>0 AND quantity<=minimum_stock),0) low,COALESCE(SUM(quantity=0),0) out_count FROM parts')->fetch_assoc();$repairs=[];
if($pageRole==='technician'){$userId=(int)$user['id'];$statement=$link->prepare("SELECT repair_id,customer_name,phone_model FROM repairs WHERE user_id=? AND LOWER(repair_status) NOT IN ('completed','collected','cancelled') ORDER BY repairs_created_at DESC");$statement->bind_param('i',$userId);$statement->execute();$repairs=$statement->get_result()->fetch_all(MYSQLI_ASSOC);}
$deviceOptions=[];$deviceQuery=$link->query("SELECT DISTINCT parts_compatible_device FROM parts WHERE parts_compatible_device IS NOT NULL AND parts_compatible_device<>'' ORDER BY parts_compatible_device");foreach($deviceQuery->fetch_all(MYSQLI_ASSOC) as $deviceRow){foreach(explode(',',(string)$deviceRow['parts_compatible_device']) as $deviceName){$deviceName=trim($deviceName);if($deviceName!=='')$deviceOptions[$deviceName]=$deviceName;}}$deviceOptions=array_values($deviceOptions);sort($deviceOptions,SORT_NATURAL|SORT_FLAG_CASE);$deviceValues=$edit?array_values(array_filter(array_map('trim',explode(',',(string)$edit['parts_compatible_device'])))):[''];if(!$deviceValues)$deviceValues=[''];$flash=$_SESSION['inv_flash']??null;unset($_SESSION['inv_flash']);$label=$pageRole==='admin'?'Inventory control':($pageRole==='technician'?'Parts for repairs':'Product availability');$initials=strtoupper(substr((string)$user['name'],0,1));
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=inv_h($label)?> · PRISM</title><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Mono:wght@700&display=swap" rel="stylesheet"><script src="https://cdn.tailwindcss.com/3.4.17"></script><script src="https://cdn.jsdelivr.net/npm/lucide@0.577.0/dist/umd/lucide.min.js"></script><link rel="stylesheet" href="/SQA_Prism/css/style.css"><link rel="stylesheet" href="../../css/inventory-page.css?v=9"><link rel="stylesheet" href="../../css/inventory.css?v=<?=filemtime(__DIR__.'/../../css/inventory.css')?>"><script src="../../js/inventory.js?v=<?=filemtime(__DIR__.'/../../js/inventory.js')?>" defer></script><script src="../../js/inventory-validation.js?v=2" defer></script></head><body><div class="shell"><aside class="side" aria-label="Primary navigation">
    <div class="brand text-lg mb-9"><span class="mark">P</span><span>PRISM</span></div>
    <div class="session mb-5 px-2">
        <span class="text-[10px] font-bold tracking-widest text-slate-500">WORKSPACE</span>
        <div id="side-role" class="mt-1 text-sm text-white font-semibold"><?=inv_h($user['role'])?></div>
    </div>
    <nav id="nav-list" class="flex-1" aria-label="Main navigation"></nav>
    <div class="mt-auto">
        <button id="signout-side" class="nav" type="button" onclick="logout()">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17l5-5-5-5m5 5H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
            <span class="txt">Sign out</span>
        </button>
    </div>
</aside><main class="main"><header class="top">
    <div>
        <p class="eyebrow">PRISM OPERATIONS</p>
        <h1 id="page-title" class="text-3xl font-bold mt-1"><?=inv_h($label)?></h1>
    </div>
    <div class="flex gap-2 items-center flex-wrap">
        <button id="notification-button" class="btn secondary" type="button" aria-label="Notifications"><i data-lucide="bell" width="17"></i></button>
        <button id="profile-button" class="btn secondary" type="button">
            <span id="avatar" class="rounded-full bg-slate-800 text-white w-6 h-6 inline-flex items-center justify-center text-xs"><?=inv_h($initials)?></span>
            <span id="profile-name" class="mobile-hide"><?=inv_h($user['name'])?></span>
            <i data-lucide="chevron-down" width="15"></i>
        </button>
    </div>
</header>
<?php if($flash):?><div class="flash <?=inv_h($flash[0])?>"><?=inv_h($flash[1])?></div><?php endif?><div class="welcome"><div><span class="promo-tag"><?=strtoupper(inv_h($pageRole))?> WORKSPACE</span><h2><?=$pageRole==='admin'?'Know what is on every shelf.':($pageRole==='technician'?'Find the right part for the repair.':'Check availability before promising it.')?></h2><p class="role-note"><?=$pageRole==='admin'?'Manage the catalogue, prices, and stock levels.':($pageRole==='technician'?'Look up active parts and record usage for your open repair jobs.':'Check active products and record customer sales.')?></p></div><?php if($pageRole==='admin'):?><a class="btn primary" href="?action=new">＋ Add inventory part</a><?php endif?></div><section class="stats"><article class="stat-card violet"><span class="stat-icon">▦</span><span>Parts tracked</span><strong><?=number_format((int)$stats['total'])?></strong><small>Items in catalogue</small></article><article class="stat-card amber"><span class="stat-icon">!</span><span>Low stock</span><strong><?=number_format((int)$stats['low'])?></strong><small>At or below minimum</small></article><article class="stat-card teal"><span class="stat-icon">○</span><span>Out of stock</span><strong><?=number_format((int)$stats['out_count'])?></strong><small>Need restocking</small></article></section>
<?php if($pageRole==='admin'&&$restockPart):?><div class="inv-modal-backdrop" id="restockModal" role="dialog" aria-modal="true" aria-labelledby="restockTitle"><section class="card form-card inv-modal restock-modal"><div class="section-head"><div><span class="eyebrow">RESTOCK PART</span><h2 id="restockTitle">Add stock quantity</h2><p class="muted"><?=inv_h($restockPart['parts_name'])?> · <?=inv_h($restockPart['sku'])?> · Current stock: <?=inv_h($restockPart['quantity'])?></p></div><a class="close-link" href="<?=inv_h(basename(__FILE__))?>" aria-label="Close">×</a></div><form class="stack restock-form" method="post"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="restock"><input type="hidden" name="id" value="<?=inv_h($restockPart['parts_id'])?>"><label>Quantity to add<input class="input" type="number" name="quantity" min="1" step="1" value="1" required autofocus></label><div class="form-actions"><a class="btn ghost" href="<?=inv_h(basename(__FILE__))?>">Cancel</a><button class="btn primary" id="addStockButton" type="button" onclick="requestInventoryConfirmation(this.form, 'restock')">＋ Add stock</button></div></form></section></div><?php endif?><?php if($pageRole==='admin'&&(isset($_GET['action'])||$edit)):?><div class="inv-modal-backdrop" id="inventoryModal" role="dialog" aria-modal="true" aria-labelledby="inventoryModalTitle"><section class="card form-card inv-modal"><div class="section-head"><div><span class="eyebrow"><?=$edit?'EDIT PART':'NEW PART'?></span><h2 id="inventoryModalTitle"><?=$edit?'Update inventory details':'Add a part to inventory'?></h2></div><a class="close-link" href="<?=inv_h(basename(__FILE__))?>" aria-label="Close">×</a></div><form class="grid-form" method="post"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="<?=$edit?'update':'create'?>"><input type="hidden" name="id" value="<?=inv_h($edit['parts_id']??'')?>"><label>SKU<input class="input" name="sku" value="<?=inv_h($edit['sku']??'')?>" required></label><label>Part name<input class="input" name="name" value="<?=inv_h($edit['parts_name']??'')?>" required></label><?php $categoryOptions=['Parts','Screen','Battery','Charging','Camera','Speaker','Accessory','Consumables','Tools'];$savedCategory=(string)($edit['parts_category']??'Parts');$knownCategory=in_array($savedCategory,$categoryOptions,true); ?><label>Category<select class="input" name="category" id="categorySelect" required><option value="">Select category</option><?php foreach($categoryOptions as $option):?><option value="<?=inv_h($option)?>" <?=$knownCategory&&$savedCategory===$option?'selected':''?>><?=inv_h($option)?></option><?php endforeach?><option value="Other" <?=!$knownCategory?'selected':''?>>Other</option></select></label><label id="otherCategoryWrap" style="<?=$knownCategory?'display:none':''?>">Other category<input class="input" id="otherCategoryInput" name="category_other" value="<?=!$knownCategory?inv_h($savedCategory):''?>" <?=!$knownCategory?'required':''?> placeholder="Enter category"></label><label>Brand<input class="input" name="brand" required value="<?=inv_h($edit['parts_brand']??'')?>"></label><div class="device-field"><span class="field-label">Compatible devices</span><div id="deviceFields"><?php foreach($deviceValues as $deviceValue):?><div class="device-row"><input class="input" name="devices[]" required list="compatibleDeviceOptions" value="<?=inv_h($deviceValue)?>" placeholder="Choose or enter a device"><button class="device-remove" type="button" aria-label="Remove device field">−</button></div><?php endforeach?></div><button class="btn ghost sm" type="button" id="addDeviceButton">＋ Add device</button><small class="field-hint">Choose a suggestion or type a compatible device model.</small><datalist id="compatibleDeviceOptions"><?php foreach($deviceOptions as $deviceOption):?><option value="<?=inv_h($deviceOption)?>"><?php endforeach?></datalist></div><label>Price (RM)<input class="input" type="number" step=".01" min="0" name="price" required value="<?=inv_h($edit['parts_price']??'0.00')?>"></label><label>Quantity<input class="input" type="number" min="0" name="quantity" required value="<?=inv_h($edit['quantity']??0)?>"></label><label>Minimum stock<input class="input" type="number" min="0" name="minimum_stock" required value="<?=inv_h($edit['minimum_stock']??5)?>"></label><div class="form-actions"><a class="btn ghost" href="<?=inv_h(basename(__FILE__))?>">Cancel</a><button class="btn primary" id="savePartButton" type="button" data-confirm-action="<?=$edit?'edit':'save'?>" onclick="requestInventoryConfirmation(this.form, this.dataset.confirmAction)">Save part →</button></div></form></section></div><?php endif?><?php if($pageRole==='admin'):?><div class="inv-confirm-backdrop" id="inventoryConfirmDialog" role="alertdialog" aria-modal="true" aria-labelledby="inventoryConfirmTitle" aria-describedby="inventoryConfirmText" hidden><section class="inv-confirm-dialog"><span class="inv-confirm-icon" aria-hidden="true">?</span><h2 id="inventoryConfirmTitle">Save changes</h2><p id="inventoryConfirmText">Are you sure you want to save your changes?</p><label class="inv-confirm-skip"><input type="checkbox" id="inventoryConfirmSkip">Do not show anymore</label><div class="inv-confirm-actions"><button class="btn ghost" type="button" onclick="cancelInventoryConfirmation()">Cancel</button><button class="btn primary" type="button" data-confirm-action onclick="approveInventoryConfirmation()">Confirm</button></div></section></div><?php endif?><section class="card table-card"><form class="search inventory-filters" method="get">
    <span aria-hidden="true">⌕</span>
    <input name="q" value="<?=inv_h($search)?>" placeholder="Search part, SKU, brand, device, or category" aria-label="Search inventory">
    <select name="category" aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach($categoryOptions as $categoryOption):?><option value="<?=inv_h($categoryOption)?>" <?=$categoryFilter===$categoryOption?'selected':''?>><?=inv_h($categoryOption)?></option><?php endforeach?>
    </select>
    <select name="stock" aria-label="Filter by stock status">
        <option value="">Any stock status</option>
        <option value="in" <?=$stockFilter==='in'?'selected':''?>>In stock</option>
        <option value="low" <?=$stockFilter==='low'?'selected':''?>>Low stock</option>
        <option value="out" <?=$stockFilter==='out'?'selected':''?>>Out of stock</option>
    </select>
    <button class="btn ghost sm" type="submit">Filter</button>
    <?php if($search!==''||$categoryFilter!==''||$stockFilter!==''):?><a class="text-link" href="<?=inv_h(basename(__FILE__))?>">Clear</a><?php endif?>
</form><div class="table-wrap"><table class="inventory-table"><thead><tr><?php if($pageRole==='admin'):?><th>SKU</th><th>Part</th><th>Category</th><th>Brand</th><th>Compatible device</th><th>Qty</th><th>Minimum</th><th>Price</th><th>Status</th><th>Actions</th><?php elseif($pageRole==='technician'):?><th>SKU</th><th>Part</th><th>Device compatibility</th><th>Category</th><th>Available</th><th>Use on repair</th><?php else:?><th>SKU</th><th>Product</th><th>Category</th><th>Brand</th><th>Availability</th><th>Price</th><th>Record sale</th><?php endif?></tr></thead><tbody><?php if(!$parts->num_rows):?><tr><td colspan="10" class="empty-row">No matching parts found.</td></tr><?php else:while($part=$parts->fetch_assoc()):$low=(int)$part['quantity']<=(int)$part['minimum_stock'];[$stockLabel,$stockClass]=inv_stock_state((int)$part['quantity'],(int)$part['minimum_stock']);?><tr><td><span class="mono"><?=inv_h($part['sku'])?></span></td><td><b><?=inv_h($part['parts_name'])?></b><?php if($pageRole==='salesperson'):?><small class="mini-label"><?=inv_h($part['parts_compatible_device'])?></small><?php endif?></td><?php if($pageRole==='admin'):?><td><?=inv_h($part['parts_category'])?></td><td><?=inv_h($part['parts_brand'])?></td><td><?=inv_h($part['parts_compatible_device'])?></td><td><span class="stock <?=$low?'low':''?>"><?=inv_h($part['quantity'])?></span></td><td><?=inv_h($part['minimum_stock'])?></td><td>RM <?=number_format((float)$part['parts_price'],2)?></td><td><span class="pill <?=inv_h($stockClass)?>"><?=inv_h($stockLabel)?></span></td><td><div class="row-actions"><a class="icon-btn" title="Edit part" aria-label="Edit part" href="?edit=<?=$part['parts_id']?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg></a><a class="icon-btn restock" title="Add stock quantity" aria-label="Add stock quantity" href="?restock=<?=$part['parts_id']?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></a><form method="post" onsubmit="return showInventoryConfirmation(event, 'delete')"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$part['parts_id']?>"><button class="icon-btn delete" title="Delete part" aria-label="Delete part"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-.9 14H5.9L5 6m4 4v6m6-6v6"/></svg></button></form></div></td><?php elseif($pageRole==='technician'):?><td><?=inv_h($part['parts_compatible_device'])?></td><td><?=inv_h($part['parts_category'])?></td><td><span class="pill <?=inv_h($stockClass)?>"><?=inv_h($stockLabel)?></span><small class="mini-label">Qty: <?=inv_h($part['quantity'])?></small></td><td><form method="post" class="inventory-actions"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="use_part"><input type="hidden" name="part_id" value="<?=$part['parts_id']?>"><select class="input" name="repair_id" required><option value="">Assigned repair</option><?php foreach($repairs as $repair):?><option value="<?=$repair['repair_id']?>">RJ-<?=str_pad((string)$repair['repair_id'],5,'0',STR_PAD_LEFT)?> · <?=inv_h($repair['customer_name'])?></option><?php endforeach?></select><input class="input" type="number" name="quantity" min="1" max="<?=max(1,(int)$part['quantity'])?>" value="1" required><button class="btn primary sm" <?=((int)$part['quantity']<1||!$repairs)?'disabled':''?>>Use</button></form></td><?php else:?><td><?=inv_h($part['parts_category'])?></td><td><?=inv_h($part['parts_brand'])?></td><td><span class="pill <?=inv_h($stockClass)?>"><?=inv_h($stockLabel)?></span><small class="mini-label">Available: <?=inv_h($part['quantity'])?></small></td><td><b>RM <?=number_format((float)$part['parts_price'],2)?></b></td><td><form method="post" class="inventory-actions"><input type="hidden" name="csrf" value="<?=inv_h(inv_csrf())?>"><input type="hidden" name="action" value="record_sale"><input type="hidden" name="part_id" value="<?=$part['parts_id']?>"><input class="input" type="text" name="customer" placeholder="Customer (optional)"><input class="input" type="number" name="quantity" min="1" max="<?=max(1,(int)$part['quantity'])?>" value="1" required><button class="btn primary sm" <?=((int)$part['quantity']<1)?'disabled':''?>>Record sale</button></form></td><?php endif?></tr><?php endwhile;endif?></tbody></table></div></section></main></div><div id="overlay-root" class="hidden"></div><div id="toast-root" aria-live="polite"></div><script>
let pendingInventoryForm = null;
let pendingInventoryAction = 'save';

function displayInventoryConfirmation(form, action) {
    const prompts = {
        delete: ['Delete part', 'Are you sure you want to delete this part? This action cannot be undone.'],
        edit: ['Save part', 'Are you sure you want to save this edited part?'],
        save: ['Save part', 'Are you sure you want to save this new part?'],
        restock: ['Add stock', 'Are you sure you want to add stock to this part?']
    };
    const prompt = prompts[action] || prompts.save;
    pendingInventoryForm = form;
    pendingInventoryAction = action;
    document.getElementById('inventoryConfirmTitle').textContent = prompt[0];
    document.getElementById('inventoryConfirmText').textContent = prompt[1];
    document.getElementById('inventoryConfirmSkip').checked = false;
    const dialog = document.getElementById('inventoryConfirmDialog');
    dialog.hidden = false;
    dialog.querySelector('[data-confirm-action]')?.focus();
}

function requestInventoryConfirmation(form, action) {
    const preferenceKey = `prism_inventory_skip_v5_${action}`;
    if (localStorage.getItem(preferenceKey) === 'true') {
        form.dataset.inventoryConfirmed = 'true';
        form.requestSubmit();
        return;
    }
    displayInventoryConfirmation(form, action);
}
function showInventoryConfirmation(event, action) {
    const form = event.currentTarget;
    if (form.dataset.inventoryConfirmed === 'true') {
        delete form.dataset.inventoryConfirmed;
        return true;
    }
    const preferenceKey = `prism_inventory_skip_v5_${action}`;
    if (localStorage.getItem(preferenceKey) === 'true') return true;

    event.preventDefault();
    displayInventoryConfirmation(form, action);
    return false;
}

function cancelInventoryConfirmation() {
    const dialog = document.getElementById('inventoryConfirmDialog');
    dialog.hidden = true;
    pendingInventoryForm = null;
}

function approveInventoryConfirmation() {
    if (!pendingInventoryForm) return;
    const preferenceKey = `prism_inventory_skip_v5_${pendingInventoryAction}`;
    if (document.getElementById('inventoryConfirmSkip').checked) {
        localStorage.setItem(preferenceKey, 'true');
    }
    const form = pendingInventoryForm;
    pendingInventoryForm = null;
    document.getElementById('inventoryConfirmDialog').hidden = true;
    form.dataset.inventoryConfirmed = 'true';
    form.requestSubmit();
}

document.querySelectorAll('form.grid-form, form.restock-form').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const actionValue = form.querySelector('input[name="action"]')?.value;
        const confirmationAction = actionValue === 'update'
            ? 'edit'
            : actionValue === 'create'
                ? 'save'
                : actionValue === 'restock'
                    ? 'restock'
                    : null;
        if (confirmationAction) showInventoryConfirmation(event, confirmationAction);
    });
});
document.addEventListener('keydown', (event) => {
    const dialog = document.getElementById('inventoryConfirmDialog');
    if (event.key === 'Escape' && dialog && !dialog.hidden) cancelInventoryConfirmation();
});
</script><script src="../../js/dashboard.js?v=<?=filemtime(__DIR__.'/../../js/dashboard.js')?>"></script><script src="../../js/profile.js?v=<?=filemtime(__DIR__.'/../../js/profile.js')?>"></script><script>initializeDashboardHeader(<?=json_encode((string)$user['name'])?>, <?=json_encode($initials)?>); makeNavigation(<?=json_encode((string)$user['role'])?>, {activePage: 'Inventory', repairsDisabled: true});</script></body></html>
