<?php
require __DIR__.'/app/bootstrap.php';
$pdo=db(); $message=''; $tab=(string)($_GET['tab']??'orders');
if (!in_array($tab,['orders','menu','account'],true)) $tab='orders';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_token(); $action=(string)($_POST['action']??'');
    if ($action==='login' && !admin()) {
        if (verify_admin((string)($_POST['password']??''))) {
            session_regenerate_id(true); $_SESSION['admin']=true;
            $_SESSION['token']=bin2hex(random_bytes(24)); redirect_to('admin.php');
        }
        $message='كلمة المرور غير صحيحة';
    } elseif (admin()) {
        if ($action==='logout') { unset($_SESSION['admin']); session_regenerate_id(true); redirect_to('admin.php'); }
        if ($action==='status') {
            $status=(string)($_POST['status']??'');
            if (in_array($status,['Pending','Preparing','Ready','Delivered','Cancelled'],true)) {
                $q=$pdo->prepare('UPDATE orders SET status=? WHERE id=?'); $q->execute([$status,(int)($_POST['id']??0)]); snapshot_save($pdo);
            }
            redirect_to('admin.php?tab=orders');
        }
        if ($action==='save') {
            $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??''));
            $cat=(string)($_POST['cat']??''); $price=filter_var($_POST['price']??null,FILTER_VALIDATE_INT);
            $active=isset($_POST['active'])?1:0;
            if (!$name || strlen($name)>240 || !in_array($cat,categories(),true) || $price===false || $price<1 || $price>1000000) {
                $message='يرجى إدخال اسم وسعر وفئة صالحين'; $tab='menu';
            } else {
                if ($id>0) {
                    $q=$pdo->prepare('UPDATE menu SET name=?,cat=?,price=?,active=? WHERE id=?');
                    $q->execute([$name,$cat,$price,$active,$id]);
                } else {
                    $q=$pdo->prepare('INSERT INTO menu(name,cat,price,active) VALUES(?,?,?,?)');
                    $q->execute([$name,$cat,$price,$active]);
                }
                snapshot_save($pdo); redirect_to('admin.php?tab=menu');
            }
        }
        if ($action==='password') {
            $old=(string)($_POST['old']??''); $new=(string)($_POST['new']??'');
            if (!verify_admin($old) || strlen($new)<10 || $new!==(string)($_POST['confirm']??'')) {
                $message='تحقق من كلمة المرور الحالية وتطابق الجديدة (10 أحرف على الأقل)'; $tab='account';
            } else {
                $q=$pdo->prepare("INSERT OR REPLACE INTO settings(key,value) VALUES('password',?)");
                $q->execute([password_record($new)]); snapshot_save($pdo); session_regenerate_id(true);
                $message='تم تغيير كلمة المرور'; $tab='account';
            }
        }
    }
}
function fields(string $action): void {
    echo '<input type="hidden" name="token" value="'.h(token()).'"><input type="hidden" name="action" value="'.h($action).'">';
}
?><!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>لوحة التحكم | دار الحطب</title><link rel="stylesheet" href="assets/site.css"></head><body>
<header class="topbar"><div class="wrap nav"><a class="brand" href="index.php"><span class="brand-mark">DH</span><span><b>DAR EL HATAB</b><small>دار الحطب</small></span></a><a href="index.php">الموقع الرئيسي ↗</a></div></header>
<main class="wrap admin-main">
<?php if ($message): ?><p class="notice"><?=h($message)?></p><?php endif ?>
<?php if (!admin()): ?>
<form method="post" class="panel narrow stack"><?php fields('login') ?><p class="kicker">DAR EL HATAB</p><h1>تسجيل دخول الإدارة</h1>
<label>كلمة المرور<input type="password" name="password" required autocomplete="current-password"></label><button class="primary">دخول</button></form>
<?php else:
$stats=$pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN status='Delivered' THEN total ELSE 0 END),0) AS revenue, COALESCE(SUM(CASE WHEN status='Pending' THEN 1 ELSE 0 END),0) AS pending FROM orders")->fetch();
$count=$pdo->query('SELECT COUNT(*) FROM menu')->fetchColumn();
?>
<div class="section-heading"><div><p class="kicker">DAR EL HATAB / ADMIN</p><h1>لوحة التحكم</h1></div>
<form method="post"><?php fields('logout') ?><button class="secondary">تسجيل الخروج</button></form></div>
<div class="stats"><div><small>كل الطلبات</small><strong><?=$stats['n']?></strong></div><div><small>قيد الانتظار</small><strong><?=$stats['pending']?></strong></div>
<div><small>مبيعات الطلبات المسلّمة</small><strong><?=$stats['revenue']?> دج</strong></div><div><small>الأصناف</small><strong><?=$count?></strong></div></div>
<nav class="tabs"><?php foreach(['orders'=>'الطلبات','menu'=>'قائمة الطعام','account'=>'الحساب'] as $k=>$label): ?>
<a class="<?=$tab===$k?'selected':''?>" href="?tab=<?=$k?>"><?=h($label)?></a><?php endforeach ?></nav>
<?php if ($tab==='orders'):
$page=max(1,(int)($_GET['page']??1)); $pages=max(1,(int)ceil($stats['n']/25)); $page=min($page,$pages);
$q=$pdo->prepare('SELECT * FROM orders ORDER BY id DESC LIMIT 25 OFFSET ?'); $q->bindValue(1,($page-1)*25,PDO::PARAM_INT); $q->execute(); $orders=$q->fetchAll();
$statuses=['Pending'=>'بانتظار','Preparing'=>'قيد التحضير','Ready'=>'جاهز','Delivered'=>'تم التسليم','Cancelled'=>'ملغي'];
?>
<h2>الطلبات</h2>
<?php if (!$orders): ?><p class="panel">لا توجد طلبات مسجلة بعد.</p><?php endif ?>
<div class="admin-list"><?php foreach($orders as $o): ?><article class="panel">
<div class="section-heading"><div><h3><?=h(order_number((int)$o['id']))?> · <?=h($o['customer'])?></h3><small><?=h($o['created'])?></small></div><strong class="price"><?=$o['total']?> دج</strong></div>
<p><a href="tel:<?=h($o['phone'])?>" dir="ltr"><?=h($o['phone'])?></a> · <?=h(['delivery'=>'توصيل','takeaway'=>'خارجي','dinein'=>'في المطعم'][$o['type']]??$o['type'])?></p>
<?php if ($o['address']): ?><p>العنوان: <?=h($o['address'])?></p><?php endif ?>
<?php if ($o['notes']): ?><p>ملاحظات: <?=h($o['notes'])?></p><?php endif ?>
<ul><?php foreach(json_decode($o['items'],true)?:[] as $m): ?><li dir="auto"><?=h($m['name'])?> × <?=h($m['qty'])?></li><?php endforeach ?></ul>
<form method="post" class="inline"><?php fields('status') ?><input type="hidden" name="id" value="<?=$o['id']?>">
<select name="status"><?php foreach($statuses as $s=>$label): ?><option value="<?=$s?>" <?=$o['status']===$s?'selected':''?>><?=h($label)?></option><?php endforeach ?></select><button class="secondary">تحديث الحالة</button></form>
</article><?php endforeach ?></div>
<nav class="tabs"><?php for($i=1;$i<=$pages;$i++): ?><a class="<?=$i===$page?'selected':''?>" href="?tab=orders&amp;page=<?=$i?>"><?=$i?></a><?php endfor ?></nav>
<?php elseif ($tab==='menu'):
$cats=translations()['ar']['cats']; $items=$pdo->query('SELECT * FROM menu ORDER BY id')->fetchAll();
?>
<h2>إضافة صنف</h2><form method="post" class="panel stack"><?php fields('save'); $m=['id'=>0,'name'=>'','price'=>'','cat'=>'pizza','active'=>1]; require __DIR__.'/app/menu-form.php'; ?></form>
<h2>تعديل الأصناف</h2><div class="admin-list"><?php foreach($items as $m): ?><form method="post" class="panel stack"><?php fields('save'); require __DIR__.'/app/menu-form.php'; ?></form><?php endforeach ?></div>
<?php else: ?><form method="post" class="panel narrow stack"><?php fields('password') ?><h2>تغيير كلمة المرور</h2>
<label>الحالية<input type="password" name="old" required autocomplete="current-password"></label>
<label>الجديدة<input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
<label>تأكيد الجديدة<input type="password" name="confirm" required minlength="10" autocomplete="new-password"></label><button class="primary">حفظ</button></form>
<?php endif; endif ?>
</main></body></html>
