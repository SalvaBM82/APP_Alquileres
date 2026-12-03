<?php
declare(strict_types=1);
function xlsx_escape(string $s): string {
 $s=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',$s)??'';
 return htmlspecialchars($s,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function xlsx_column(int $i): string {$s='';while($i>0){$i--; $s=chr(65+$i%26).$s;$i=intdiv($i,26);}return $s;}
function xlsx_write(array $sheets,string $path): void {
 if(!class_exists('ZipArchive'))throw new RuntimeException('El servidor necesita la extensión PHP zip para exportar Excel.');
 $zip=new ZipArchive();if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('No se pudo crear el archivo Excel.');
 $head='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
 $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';$pkg='http://schemas.openxmlformats.org/package/2006/relationships';
 $types=$head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
 $work=$head.'<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets>';$rels=$head.'<Relationships xmlns="'.$pkg.'">';$n=0;
 try{
  foreach($sheets as $name=>$rows){$n++;$work.='<sheet name="'.xlsx_escape($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';$rels.='<Relationship Id="rId'.$n.'" Type="'.$rel.'/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';$types.='<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
   $xml=$head.'<worksheet xmlns="'.$ns.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="38" customWidth="1"/><col min="2" max="14" width="20" customWidth="1"/></cols><sheetData>';
   foreach($rows as $r=>$row){$i=$r+1;$xml.='<row r="'.$i.'">';foreach(array_values($row) as $j=>$v){$cell=xlsx_column($j+1).$i;
    if(is_int($v)||is_float($v)){$number=is_int($v)?(string)$v:number_format($v,2,'.','');$xml.='<c r="'.$cell.'" s="2"><v>'.$number.'</v></c>';}
    else $xml.='<c r="'.$cell.'" t="inlineStr"'.($i===1?' s="1"':'').'><is><t xml:space="preserve">'.xlsx_escape((string)$v).'</t></is></c>';
   }$xml.='</row>';}
   if(!$zip->addFromString('xl/worksheets/sheet'.$n.'.xml',$xml.'</sheetData></worksheet>'))throw new RuntimeException('No se pudo guardar una hoja.');
  }
  $zip->addFromString('[Content_Types].xml',$types.'</Types>');
  $zip->addFromString('_rels/.rels',$head.'<Relationships xmlns="'.$pkg.'"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
  $zip->addFromString('xl/workbook.xml',$work.'</sheets></workbook>');
  $zip->addFromString('xl/_rels/workbook.xml.rels',$rels.'<Relationship Id="rId'.($n+1).'" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>');
  $zip->addFromString('xl/styles.xml',$head.'<styleSheet xmlns="'.$ns.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF2859A6"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
 }finally{if(!$zip->close())throw new RuntimeException('No se pudo finalizar Excel.');}
}
