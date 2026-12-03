<?php
declare(strict_types=1);
/** Formato nacional de nueve cifras, sin inferir un país no indicado. */
function contact_phone_normalize($value): string {
    if($value===null)return '';
    if(!is_string($value)||strlen($value)>100)throw new RuntimeException('Introduce un teléfono válido.');
    $value=trim($value);
    if($value==='')return '';
    if(!preg_match('/^\+?[0-9\p{Zs}\t().-]+$/uD',$value))throw new RuntimeException('Introduce un único teléfono con cifras y, si corresponde, prefijo internacional.');
    $number=preg_replace('/[\p{Zs}\t().-]/u','',$value);
    if(str_starts_with($number,'00'))$number='+'.substr($number,2);
    if(!preg_match('/^(?:\+?[0-9]{7,15})$/D',$number)||str_starts_with($number,'+0'))throw new RuntimeException('Introduce un teléfono de 7 a 15 cifras con un prefijo válido si es internacional.');
    if(preg_match('/^(\+34)?([0-9]{3})([0-9]{3})([0-9]{3})$/D',$number,$m))
        return ($m[1]!==''?$m[1].' ':'').$m[2].' '.$m[3].' '.$m[4];
    // No deducir códigos de país ni separar números extranjeros arbitrariamente.
    return $number;
}
/** Los registros antiguos no reconocidos se muestran sin perder información. */
function contact_phone_display($value): string {
    try{return contact_phone_normalize($value);}catch(RuntimeException $e){return trim((string)$value);}
}
function contact_phone_save($value,$previous=null): string {
    try{return contact_phone_normalize($value);}catch(RuntimeException $e){
        if(is_string($value)&&$previous!==null&&trim($value)===trim((string)$previous))return trim($value);
        throw $e;
    }
}
function contact_render($phone,$email): void {
    $phone=contact_phone_display($phone);$email=trim((string)$email);
    ?><div class="contact-details"><?php if($phone!==''):?><span class="contact-phone"><?=e($phone)?></span><?php endif;if($email!==''):?><span class="contact-email"><?=e($email)?></span><?php endif;if($phone===''&&$email===''):?><span class="muted">—</span><?php endif;?></div><?php
}
