<?php

declare(strict_types=1);

namespace Commerce\Modules\ImportExport\Application;

use Commerce\Core\I18n\CanonicalUiText;
use Doctrine\DBAL\Connection;
use RuntimeException;
use ZipArchive;

final readonly class UniversalCatalogImportService
{
    private const MAX_BYTES = 268435456;
    private const MAX_XLSX_BYTES = 20971520;
    private const MAX_ROWS = 10000;
    private const TARGET_FIELDS = ['sku','name','price','currency','stock_quantity','unit_code','gtin','mpn','brand_id','brand','category_ids','slug','short_description','description','status','product_type'];

    public function __construct(private CatalogCsvService $catalogCsv, private CatalogTranslationImportService $translations, private Connection $db, private string $projectDir) {}

    /** @return list<array<string,mixed>> */
    public function profiles(int $storeId): array
    {
        try {
            if (!$this->db->createSchemaManager()->tablesExist(['mc_import_profile'])) return [];
            return $this->db->fetchAllAssociative('SELECT id,name,source_format,mapping_json,updated_at FROM mc_import_profile WHERE store_id=? ORDER BY name',[$storeId]);
        } catch (\Throwable) { return []; }
    }

    /** @return array<string,string> */
    public function profileMapping(int $storeId,int $id): array
    {
        if($id<1)return [];
        $raw=$this->db->fetchOne('SELECT mapping_json FROM mc_import_profile WHERE id=? AND store_id=?',[$id,$storeId]);
        if(!is_string($raw)||$raw==='')return [];
        try{$map=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\Throwable){return [];}
        if(!is_array($map))return [];$out=[];foreach($map as $k=>$v)if(is_string($k)&&is_string($v)&&in_array($k,self::TARGET_FIELDS,true))$out[$k]=$v;return $out;
    }

    /** @param array<string,string> $mapping */
    public function saveProfile(int $storeId,string $name,string $format,array $mapping): void
    {
        $name=trim($name);if($name===''||mb_strlen($name)>190)return;
        $clean=[];foreach($mapping as $k=>$v)if(in_array($k,self::TARGET_FIELDS,true)&&is_string($v)&&$v!=='')$clean[$k]=$v;
        $now=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $existing=$this->db->fetchOne('SELECT id FROM mc_import_profile WHERE store_id=? AND name=?',[$storeId,$name]);
        $data=['source_format'=>in_array($format,['csv','xlsx'],true)?$format:'csv','mapping_json'=>json_encode($clean,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>$now];
        if($existing!==false){$this->db->update('mc_import_profile',$data,['id'=>(int)$existing]);return;}
        $this->db->insert('mc_import_profile',['store_id'=>$storeId,'name'=>$name,...$data,'created_at'=>$now]);
    }

    /** @return array{token:string,format:string,headers:list<string>,sample:list<array<string,string>>,suggestions:array<string,string>,multilingual:array<string,array<string,string>>} */
    public function stage(string $path, string $originalName, int $storeId, ?string $normalizedFormat = null): array
    {
        $size = filesize($path);
        if (!is_int($size) || $size < 1 || $size > self::MAX_BYTES) throw new \DomainException(CanonicalUiText::get('import.universal.error.file_size'));
        $sourceFormat = $this->format($originalName);
        $format = $normalizedFormat ?? $sourceFormat;
        if (in_array($format, ['xml', 'yml', 'json'], true)) {
            $converted = tempnam(sys_get_temp_dir(), 'nx-feed-');
            if ($converted === false) throw new RuntimeException(CanonicalUiText::get('import.universal.error.temp_create'));
            try {
                StructuredCatalogReader::toCsv($path, $format, $converted);
                return $this->stage($converted, $originalName, $storeId, 'csv');
            } finally {
                @unlink($converted);
            }
        }
        if ($format === 'xlsx' && $size > self::MAX_XLSX_BYTES) {
            throw new \DomainException(CanonicalUiText::get('import.universal.error.xlsx_size'));
        }
        $index = $format === 'csv' ? SpreadsheetReader::indexCsv($path) : null;
        $rows = $index !== null ? [$index['headers'], ...SpreadsheetReader::csvWindow($path, $index, 0, 7)] : $this->readXlsx($path, 8);
        if ($rows === []) throw new \DomainException(CanonicalUiText::get('import.universal.error.empty'));
        $headers = array_values(array_map(static fn($v)=>trim((string)$v), array_shift($rows)));
        if ($headers === [] || count(array_filter($headers, static fn($v)=>$v!=='')) === 0) throw new \DomainException(CanonicalUiText::get('import.universal.error.no_headers'));
        $token = bin2hex(random_bytes(20));
        $dir = rtrim($this->projectDir, '/\\') . '/var/import-staging';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException(CanonicalUiText::get('import.universal.error.staging_create'));
        $target = $dir . '/' . $token . '.' . $format;
        if (!@copy($path, $target)) throw new RuntimeException(CanonicalUiText::get('import.universal.error.staging_copy'));
        @chmod($target, 0600);
        file_put_contents($dir . '/' . $token . '.json', json_encode(['name'=>$originalName,'format'=>$format,'source_format'=>$sourceFormat,'created'=>time(),'store_id'=>$storeId,'index'=>$index], JSON_THROW_ON_ERROR));
        @chmod($dir . '/' . $token . '.json', 0600);
        $sample = [];
        foreach ($rows as $row) {
            $assoc=[];foreach($headers as $i=>$header){if($header!=='')$assoc[$header]=(string)($row[$i]??'');}
            $sample[]=$assoc;
        }
        return ['token'=>$token,'format'=>$sourceFormat,'headers'=>$headers,'sample'=>$sample,'suggestions'=>$this->suggestions($headers),'multilingual'=>$this->multilingualHeaders($headers)];
    }

    /** @param array<string,string> $mapping @return array<string,mixed> */
    public function process(string $token, array $mapping, int $storeId, int $marketId, string $locale, bool $apply, int $offset = 0, ?int $limit = null, bool $background = false, ?array $updateFields = null, bool $existingOnly = false): array
    {
        if (preg_match('/^[a-f0-9]{40}$/D', $token)!==1) throw new \DomainException(CanonicalUiText::get('import.universal.error.token'));
        $dir=rtrim($this->projectDir,'/\\').'/var/import-staging';
        $metaPath=$dir.'/'.$token.'.json';
        if(!is_file($metaPath))throw new \DomainException(CanonicalUiText::get('import.universal.error.session_expired'));
        $meta=json_decode((string)file_get_contents($metaPath),true,16,JSON_THROW_ON_ERROR);
        if ((int) ($meta['store_id'] ?? 0) !== $storeId) throw new \DomainException(CanonicalUiText::get('import.universal.error.token'));
        $format=(string)($meta['format']??'');if(!in_array($format,['csv','xlsx'],true))throw new \DomainException(CanonicalUiText::get('import.universal.error.format'));$path=$dir.'/'.$token.'.'.$format;
        if (!$background && is_file($dir.'/'.$token.'.job.json')) throw new \DomainException(CanonicalUiText::get('import.universal.error.queued'));
        if(!is_file($path)||(!$background && filemtime($path)<time()-7200))throw new \DomainException(CanonicalUiText::get('import.universal.error.session_expired'));
        $clean=[];foreach($mapping as $target=>$source){if(in_array($target,self::TARGET_FIELDS,true)&&is_string($source)&&$source!=='')$clean[$target]=$source;}
        foreach(($existingOnly?['sku']:['sku','price']) as $required){if(!isset($clean[$required]))throw new \DomainException(CanonicalUiText::get('import.universal.error.required_mapping', ['field' => $required]));}
        if ($existingOnly && $updateFields === ['price'] && !isset($clean['price'])) throw new \DomainException(CanonicalUiText::get('import.universal.error.required_mapping', ['field'=>'price']));
        $offset = max(0, $offset);
        if ($format === 'csv') {
            $index = $meta['index'] ?? null;
            if (!is_array($index)) throw new \DomainException(CanonicalUiText::get('import.universal.error.session_expired'));
            $totalRows = (int) $index['total'];
            $headers = array_map(static fn($v) => trim((string) $v), $index['headers']);
            if ($limit === null && $totalRows > self::MAX_ROWS) {
                if ($apply) throw new \DomainException(CanonicalUiText::get('import.universal.error.use_batches'));
                // Large previews are sampled, not falsely presented as a full-file validation.
                $limit = self::MAX_ROWS;
            }
            $rows = SpreadsheetReader::csvWindow($path, $index, $offset, $limit ?? self::MAX_ROWS);
        } else {
            $rows = $this->readXlsx($path, self::MAX_ROWS + 2);
            $headers = array_values(array_map(static fn($v) => trim((string)$v), array_shift($rows) ?? []));
            $totalRows = count($rows);
            if ($totalRows > self::MAX_ROWS) throw new \DomainException(CanonicalUiText::get('import.universal.error.xlsx_rows'));
            if ($limit !== null) $rows = array_slice($rows, $offset, max(1, $limit));
        }
        $lastStep = $offset + count($rows) >= $totalRows;
        $index=[];foreach($headers as $i=>$h){if($h!=='')$index[$h]=$i;}
        foreach($clean as $target=>$source){if(!isset($index[$source]))throw new \DomainException(CanonicalUiText::get('import.universal.error.column_missing', ['column' => $source]));}
        $ml=$this->multilingualHeaders($headers);
        $baseLocaleFields=$ml[$locale]??[];
        if(!isset($clean['name'])&&!isset($baseLocaleFields['name'])){foreach($ml as $fields){if(isset($fields['name'])){$baseLocaleFields=$fields;break;}}}
        if(!$existingOnly&&!isset($clean['name'])&&!isset($baseLocaleFields['name']))throw new \DomainException(CanonicalUiText::get('import.universal.error.required_mapping', ['field' => 'name']));
        $tmp=tempnam(sys_get_temp_dir(),'nexora-import-');if($tmp===false)throw new RuntimeException(CanonicalUiText::get('import.universal.error.temp_create'));
        $fh=fopen($tmp,'wb');if($fh===false)throw new RuntimeException(CanonicalUiText::get('import.universal.error.temp_open'));
        $targets=array_keys($clean);if(!in_array('name',$targets,true))$targets[]='name';
        foreach(['slug','short_description','description'] as $field)if(!isset($clean[$field])&&isset($baseLocaleFields[$field]))$targets[]=$field;
        fputcsv($fh,$targets,',','"','');
        $count=0;foreach($rows as $row){if(++$count>self::MAX_ROWS)break;$out=[];foreach($targets as $target){if(isset($clean[$target])){$source=$clean[$target];$out[]=(string)($row[$index[$source]]??'');continue;}$source=$baseLocaleFields[$target]??'';$out[]=$source!==''?(string)($row[$index[$source]]??''):'';}fputcsv($fh,$out,',','"','');}fclose($fh);
        try{
            $result=$apply?$this->catalogCsv->import($tmp,$storeId,$marketId,$locale,$updateFields,$existingOnly,$offset):$this->catalogCsv->preview($tmp,$storeId,$marketId,$locale,$updateFields,$existingOnly,$offset);
            if($apply && $ml!==[]){
                $eligible=array_fill_keys($result['created_skus']??[],true);
                if($updateFields===null||in_array('translations',$updateFields,true))$eligible+=array_fill_keys($result['updated_skus']??[],true);
                foreach($rows as $row){
                    $skuSource=$clean['sku']??''; if($skuSource===''||!isset($index[$skuSource]))continue;
                    $sku=trim((string)($row[$index[$skuSource]]??'')); if($sku===''||!isset($eligible[$sku]))continue;
                    foreach($ml as $loc=>$fields){
                        $data=[]; foreach($fields as $field=>$header){$data[$field]=(string)($row[$index[$header]]??'');}
                        if(trim((string)($data['name']??''))==='')continue;
                        try{$this->translations->upsertBySku($storeId,$sku,$loc,$data);}catch(\Throwable $e){$result['translation_failed']=((int)($result['translation_failed']??0))+1;if(count($result['errors']??[])<50)$result['errors'][]=$sku.' ['.$loc.']: '.($e instanceof \DomainException?$e->getMessage():CanonicalUiText::get('import.universal.error.process'));}
                    }
                }
            }
            unset($result['created_skus'],$result['updated_skus']);
            $result['sampled']=!$apply && !$lastStep;$result['total']=$totalRows;$result['offset']=max(0,$offset);$result['step']=count($rows);$result['done']=$lastStep;
            return $result;
        } finally {@unlink($tmp);if($apply&&$lastStep&&!$background){@unlink($path);@unlink($metaPath);}}
    }

    /** A null list retains the usual mapped-field behavior; an empty list means create only. */
    public static function updateFields(string $policy, array $fields): ?array
    {
        if ($policy === 'all') return null;
        if ($policy === 'create_only') return [];
        if ($policy !== 'selected') return [];
        $allowed=['name','price','currency','stock_quantity','unit_code','gtin','mpn','brand_id','brand','category_ids','short_description','description','status','translations'];
        return array_values(array_intersect($allowed,array_filter($fields,'is_string')));
    }

    /** @return list<list<string>> */
    private function readXlsx(string $path,int $limit): array { return SpreadsheetReader::readXlsx($path,$limit); }

    private function format(string $name): string{$ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));if(!in_array($ext,['csv','xlsx','xml','yml','json'],true))throw new \DomainException(CanonicalUiText::get('import.universal.error.format'));return $ext;}
    /** @param list<string> $headers @return array<string,array<string,string>> */
    private function multilingualHeaders(array $headers): array
    {
        $out=[];
        foreach($headers as $header){
            if(preg_match('/^(name|slug|short_description|description|meta_title|meta_description)\[([a-z]{2}(?:-[A-Z]{2})?)\]$/D',trim($header),$m)!==1)continue;
            $out[$m[2]][$m[1]]=$header;
        }
        return $out;
    }

    /** @param list<string> $headers @return array<string,string> */
    private function suggestions(array $headers): array
    {
        $aliases = require $this->projectDir . '/resources/import/column_aliases.php';
        $norm=[];foreach($headers as $h)$norm[mb_strtolower(trim($h))]=$h;$out=[];foreach($aliases as $target=>$names)foreach($names as $alias)if(isset($norm[$alias])){$out[$target]=$norm[$alias];break;}return $out;
    }
}
