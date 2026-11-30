<?php
namespace App\ClubUnio\Services;

final class MobileReleaseCatalog
{
    public function publicEntries(): array
    {
        $rows=config('clubunio-mobile-releases.entries',[]);
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>20)return [];
        $result=[];$seen=[];
        foreach($rows as $row) {
            if(!is_array($row)||!is_string($row['package']??null)||!preg_match('/^[A-Za-z][A-Za-z0-9_.-]{2,179}$/D',$row['package'])
                ||!in_array($row['platform']??null,['ios','android'],true)||!is_string($row['version']??null)
                ||!preg_match('/^[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}$/D',$row['version'])
                ||!is_int($row['build']??null)||$row['build']<1||$row['build']>2147483647||!is_string($row['url']??null)||strlen($row['url'])>500)continue;
            $uri=parse_url($row['url']);
            if(!$uri||($uri['scheme']??null)!=='https'||isset($uri['user'])||isset($uri['pass'])||isset($uri['port'])||isset($uri['fragment']))continue;
            $host=$uri['host']??'';$path=$uri['path']??'';
            parse_str($uri['query']??'',$query);
            $valid=$row['platform']==='android'
                ? ($host==='play.google.com'&&$path==='/store/apps/details'&&($query['id']??null)===$row['package'])
                : (($host==='apps.apple.com'&&preg_match('~/id[0-9]+$~D',$path))
                    ||($host==='testflight.apple.com'&&preg_match('~^/join/[A-Za-z0-9]+$~D',$path)));
            if(!$valid)continue;
            $key=$row['package'].':'.$row['platform'];
            if(isset($seen[$key]))return []; // Ambiguous catalog: show no update rather than a wrong one.
            $seen[$key]=true;
            $result[]=array_intersect_key($row,array_flip(['package','platform','version','build','url']));
        }
        return $result;
    }
}
