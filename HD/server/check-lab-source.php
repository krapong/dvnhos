<?php
require __DIR__.'/lab-sync.php';
try {
    $rows=hd_fetch_labs(hd_registry(),'2026-10-01','2026-12-10');
    $invalid=[];
    foreach($rows as $row) foreach($row as $field=>$value) if(is_string($value)&&!mb_check_encoding($value,'UTF-8'))$invalid[$field]=($invalid[$field]??0)+1;
    echo json_encode(['rows'=>count($rows),'invalid_utf8_fields'=>$invalid],JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e){echo get_class($e).': '.str_replace((string)getenv('HD_DB_PASSWORD'),'[redacted]',$e->getMessage()).PHP_EOL;exit(1);}
