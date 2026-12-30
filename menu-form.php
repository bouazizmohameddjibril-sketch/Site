<input type="hidden" name="id" value="<?=h($m['id'])?>">
<label>اسم الصنف<input name="name" value="<?=h($m['name'])?>" required maxlength="100" dir="auto"></label>
<label>الفئة<select name="cat"><?php foreach($cats as $key=>$label): ?><option value="<?=h($key)?>" <?=$m['cat']===$key?'selected':''?>><?=h($label)?></option><?php endforeach ?></select></label>
<label>السعر (دج)<input type="number" name="price" min="1" max="1000000" value="<?=h($m['price'])?>" required></label>
<label class="check"><input type="checkbox" name="active" <?=$m['active']?'checked':''?>> متاح للطلب</label>
<button class="secondary">حفظ الصنف</button>
