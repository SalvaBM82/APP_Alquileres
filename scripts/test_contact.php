<?php
require __DIR__.'/../app/contact.php';
$cases=[
 ['600123456','600 123 456'],['600 12 34 56','600 123 456'],['600-123-456','600 123 456'],
 ['+34 600123456','+34 600 123 456'],['0034 600 123 456','+34 600 123 456'],
 ['+44 7700 900123','+447700900123'],['(600) 123456','600 123 456'],['',''],[null,'']
];
foreach($cases as [$input,$expected])if(contact_phone_normalize($input)!==$expected)throw new RuntimeException('Formato incorrecto: '.var_export($input,true));
foreach(['abc','12','+034600123456','600123456 / 700123456'] as $bad){
    try{contact_phone_normalize($bad);}catch(RuntimeException $e){continue;}
    throw new RuntimeException('Formato inválido aceptado.');
}
if(contact_phone_display('antiguo')!=='antiguo'||contact_phone_save('antiguo','antiguo')!=='antiguo')throw new RuntimeException('Se ha perdido un dato histórico.');
echo "14 comprobaciones de contacto superadas.\n";
