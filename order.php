<?php
require __DIR__.'/app/bootstrap.php';
$lang=language(); $t=translations()[$lang];
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_token();
    $customer=trim((string)($_POST['customer']??''));
    $phone=trim((string)($_POST['phone']??''));
    $address=trim((string)($_POST['address']??''));
    $notes=trim((string)($_POST['notes']??''));
    $type=(string)($_POST['type']??'');
    $items=json_decode((string)($_POST['items']??''),true);
    if (!$customer || strlen($customer)>300 || !$phone || strlen($phone)>30 ||
        strlen($address)>750 || strlen($notes)>1500 || !in_array($type,['delivery','takeaway','dinein'],true) ||
        ($type==='delivery' && !$address) || !is_array($items) || count($items)<1 || count($items)>100) {
        $error=$t['validationErr'];
    } else {
        $pdo=db(); $lookup=$pdo->prepare('SELECT * FROM menu WHERE id=? AND active=1');
        $snapshot=[]; $total=0; $seen=[];
        foreach($items as $line) {
            if (!is_array($line)) { $error=$t['validationErr']; break; }
            $id=filter_var($line['id']??null,FILTER_VALIDATE_INT);
            $qty=filter_var($line['qty']??null,FILTER_VALIDATE_INT);
            if (!$id || !$qty || $qty<1 || $qty>99 || isset($seen[$id])) { $error=$t['validationErr']; break; }
            $seen[$id]=true; $lookup->execute([$id]); $m=$lookup->fetch();
            if (!$m) { $error='Menu changed. Please return and choose available items.'; break; }
            $snapshot[]=['id'=>$id,'name'=>$m['name'],'price'=>(int)$m['price'],'qty'=>$qty];
            $total+=(int)$m['price']*$qty;
        }
        if (!$error) {
            $fee=$type==='delivery'?100:0; $total+=$fee;
            $q=$pdo->prepare('INSERT INTO orders(created,customer,phone,address,notes,type,items,fee,total,status) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $q->execute([date('Y-m-d H:i:s'),$customer,$phone,$type==='delivery'?$address:'',$notes,$type,json_encode($snapshot,JSON_UNESCAPED_UNICODE),$fee,$total,'Pending']);
            $number=order_number((int)$pdo->lastInsertId());
            snapshot_save($pdo);
            $msg="DAR EL HATAB\nOrder: $number\nName: $customer\nPhone: $phone\nType: $type\n";
            if ($type==='delivery') $msg.="Address: $address\n";
            if ($notes) $msg.="Notes: $notes\n";
            foreach($snapshot as $m) $msg.="• {$m['name']} x{$m['qty']} = ".($m['price']*$m['qty'])." DA\n";
            if ($fee) $msg.="Delivery: $fee DA\n";
            $msg.="Total: $total DA";
            $_SESSION['receipt']=['number'=>$number,'url'=>'https://wa.me/213559749390?text='.rawurlencode($msg)];
            $_SESSION['token']=bin2hex(random_bytes(24));
            redirect_to('order.php');
        }
    }
}
$receipt=$_SESSION['receipt']??null;
?><!doctype html><html lang="<?=h($lang)?>" dir="<?=$lang==='ar'?'rtl':'ltr'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>DAR EL HATAB</title><link rel="stylesheet" href="assets/site.css"></head>
<body><main class="wrap narrow panel">
<?php if ($error): ?><h1><?=h($error)?></h1>
<?php elseif ($receipt): ?><p class="kicker">DAR EL HATAB</p><h1><?=h(['ar'=>'تم تسجيل طلبك','fr'=>'Commande enregistrée','en'=>'Order recorded','tr'=>'Sipariş kaydedildi'][$lang])?></h1>
<p><?=h($receipt['number'])?></p>
<p><?=h(['ar'=>'أرسل رسالة واتساب لإبلاغ المطعم بطلبك.','fr'=>'Envoyez le message WhatsApp au restaurant.','en'=>'Send the WhatsApp message to notify the restaurant.','tr'=>'Restorana WhatsApp mesajını gönderin.'][$lang])?></p>
<a class="primary" href="<?=h($receipt['url'])?>">WhatsApp ↗</a>
<?php else: ?><p><?=h($t['emptyCart'])?></p><?php endif ?>
<p><a href="index.php#menu"><?=h($t['ctaMenu'])?> →</a></p></main></body></html>
