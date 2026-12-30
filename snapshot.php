<?php
// SQLite file snapshots for hosts that keep all application files in htdocs.
function snapshot_connect(): PDO {
    $dir=__DIR__.'/storage';
    $lock=fopen($dir.'/db-lock.php','c+');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Database lock unavailable');
    $file=tempnam(sys_get_temp_dir(),'dhsqlite');
    if ($file===false || realpath(dirname($file))!==realpath(sys_get_temp_dir()))
        throw new RuntimeException('Temporary directory unavailable');
    $state=$dir.'/database.php';
    if (is_file($state)) {
        $encoded=require $state;
        $bytes=base64_decode((string)$encoded,true);
        if ($bytes===false || file_put_contents($file,$bytes)===false) throw new RuntimeException('Database snapshot unavailable');
    }
    $GLOBALS['snapshot_file']=$file;
    register_shutdown_function(function() use ($file,$lock) {
        if (is_file($file)) unlink($file);
        flock($lock,LOCK_UN); fclose($lock);
    });
    return new PDO('sqlite:'.$file);
}
function snapshot_save(PDO $pdo): void {
    $bytes=file_get_contents($GLOBALS['snapshot_file']);
    if ($bytes===false || substr($bytes,0,15)!=='SQLite format 3') throw new RuntimeException('Database snapshot unavailable');
    $target=__DIR__.'/storage/database.php';
    $next=__DIR__.'/storage/database-next.php';
    $data="<?php return '".base64_encode($bytes)."';\n";
    if (file_put_contents($next,$data)===false || !rename($next,$target))
        throw new RuntimeException('Database snapshot could not be saved');
}
