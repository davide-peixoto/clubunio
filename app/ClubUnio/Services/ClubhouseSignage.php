<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account,Setting,Tenant};
use Illuminate\Support\Facades\{Crypt,DB,Validator};
use Illuminate\Validation\ValidationException;

final class ClubhouseSignage
{
    public const KEY = 'SIGNAGE_CLUBHOUSE_CONFIG';

    public function settings(Tenant $tenant): array
    {
        $defaults = ['enabled'=>true,'featured'=>null,'image'=>null,'sponsors'=>[]];
        $row = Setting::where('tenant_id',$tenant->id)->where('area','signage')->where('key',self::KEY)->where('enabled',true)->first();
        try {
            return $row ? array_replace($defaults, $this->validate(json_decode(Crypt::decryptString($row->encrypted_value),true,512,JSON_THROW_ON_ERROR),$tenant,false)) : $defaults;
        } catch (\Throwable) {
            return $defaults;
        }
    }

    public function version(Tenant $tenant): string
    {
        return hash('sha256',json_encode($this->settings($tenant),JSON_THROW_ON_ERROR));
    }

    public function validate(array $input, Tenant $tenant, bool $checkFeatured = true): array
    {
        $data = Validator::make($input,[
            'enabled'=>'sometimes|boolean', 'featured'=>['nullable','string','regex:/^[1-9][0-9]*:[0-9]+:[0-9]+$/D'],
            'image'=>'nullable|string|max:2048', 'sponsors'=>'present|array|list|max:100',
            'sponsors.*'=>'array:name,logo,starts_on,ends_on', 'sponsors.*.name'=>'required|string|max:100',
            'sponsors.*.logo'=>'required|string|max:2048', 'sponsors.*.starts_on'=>'nullable|date_format:Y-m-d',
            'sponsors.*.ends_on'=>'nullable|date_format:Y-m-d',
        ])->validate();
        foreach ($data['sponsors'] as $index=>$sponsor) {
            if (!empty($sponsor['starts_on']) && !empty($sponsor['ends_on']) && $sponsor['ends_on']<$sponsor['starts_on']) {
                throw ValidationException::withMessages(['sponsors.'.$index.'.ends_on'=>trans('clubhouse.invalid_interval')]);
            }
        }
        foreach (array_merge([$data['image'] ?? null],array_column($data['sponsors'],'logo')) as $url) {
            if ($url && ! $this->safeImage($url,$tenant)) throw ValidationException::withMessages(['image'=>trans('clubhouse_signage.safe_image')]);
        }
        if ($checkFeatured && !empty($data['featured'])) {
            [$id,$section,$item]=array_map('intval',explode(':',$data['featured']));
            $row=app(ClubhouseMenus::class)->query($tenant)->where('id',$id)->first();
            $content=$row ? app(ClubhouseMenus::class)->decode($row->structured_content) : null;
            if (!isset($content['sections'][$section]['items'][$item])) throw ValidationException::withMessages(['featured'=>trans('clubhouse_signage.invalid_featured')]);
        }
        // Compatibility field for older callers; clubhouse uses the existing public signage gate.
        return ['enabled'=>true,'featured'=>$data['featured'] ?? null,'image'=>$data['image'] ?? null,'sponsors'=>$data['sponsors']];
    }

    public function safeImage(string $url, Tenant $tenant): bool
    {
        if (preg_match('~^/(images|brand)/[a-zA-Z0-9_./-]+\.(png|jpg|jpeg|webp|svg)$~D',$url) && !str_contains($url,'..')) return true;
        if (preg_match('~^/club-logo/'.$tenant->id.'/[a-f0-9]{64}\.png$~D',$url)) return true;
        $parts=parse_url($url);
        return filter_var($url,FILTER_VALIDATE_URL) && ($parts['scheme'] ?? '')==='https'
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']) && !isset($parts['port']);
    }

    public function save(Account $actor,Tenant $tenant,array $input): void
    {
        app(ClubhouseAccess::class)->authorize($actor,$tenant,'menus.publish');
        Validator::make($input,['version'=>'required|string|size:64'])->validate();
        DB::connection('clubunio')->transaction(function()use($actor,$tenant,$input){
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ClubhouseAccess::class)->authorize($actor,$tenant,'menus.publish');
            if (!hash_equals($this->version($tenant),$input['version'])) throw ValidationException::withMessages(['version'=>trans('clubhouse.conflict')]);
            $data=$this->validate($input,$tenant);
            $row=Setting::where('tenant_id',$tenant->id)->where('area','signage')->where('key',self::KEY)->first() ?? new Setting;
            $row->forceFill(['tenant_id'=>$tenant->id,'area'=>'signage','key'=>self::KEY,'label'=>'Clubhouse signage',
                'enabled'=>true,'is_secret'=>false,'value_type'=>'string','encrypted_value'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR))])->save();
            DB::connection('clubunio')->table('clubora.setting_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,'setting_id'=>$row->id]);
        });
    }

    public function featuredChoices(Account $actor,Tenant $tenant): array
    {
        app(ClubhouseAccess::class)->authorize($actor,$tenant,'menus.publish');
        $options=[];
        foreach(app(ClubhouseMenus::class)->query($tenant)->where('status','!=','archived')->orderBy('id')->get() as $row){
            $content=app(ClubhouseMenus::class)->decode($row->structured_content);
            foreach($content['sections'] ?? [] as $s=>$section) foreach($section['items'] as $i=>$item) {
                $options[$row->id.':'.$s.':'.$i]=$row->title_de.' · '.$item['name'];
            }
        }
        return $options;
    }

    public function display(Tenant $tenant,string $date,?Account $previewActor=null,bool $drafts=false): array
    {
        Validator::make(['date'=>$date],['date'=>'required|date_format:Y-m-d'])->validate();
        $settings=$this->settings($tenant);
        $menus=app(ClubhouseMenus::class);
        if ($drafts) {
            abort_unless($previewActor,403);
            app(ClubhouseAccess::class)->authorize($previewActor,$tenant,'menus.write');
            $rows=$menus->query($tenant)->where('status','!=','archived')->where('valid_from','<=',$date)->where('valid_until','>=',$date)->orderBy('id')->get();
            $cards=$rows->map(fn($row)=>['id'=>$row->id,'structured_content'=>$row->structured_content ? app(ClubhouseMenuContent::class)->localized($menus->decode($row->structured_content),app()->getLocale()) : null])->all();
        } else {
            $cards=$menus->published($tenant,'signage',$date);
        }
        $sections=[];$featured=null;
        foreach($cards as $card) foreach($card['structured_content']['sections'] ?? [] as $s=>$section){
            $items=[];
            foreach($section['items'] as $i=>$item){
                if ($item['sold_out'] ?? false) continue;
                $item['reference']=$card['id'].':'.$s.':'.$i;
                if ($item['reference']===$settings['featured']) $featured=$item;
                $items[]=$item;
            }
            if ($items) $sections[]=['title'=>$section['title'],'category'=>$section['category'] ?? 'food','items'=>$items];
        }
        $zone=app(ClubhouseHours::class)->timezone($tenant);
        $hours=app(ClubhouseHours::class)->calendar($tenant,$date,$date);
        $brand=app(ReactUi::class)->enabled((int)$tenant->id) ? app(SignageBrandService::class)->design($tenant)
            : ['title'=>'ClubUnio','color'=>'#164b8a','ink'=>'#ffffff','logo'=>'/brand/blue-v1/clubunio-logo-horizontal-white.svg'];
        return ['sections'=>$sections,'featured'=>$featured,'image'=>$featured ? ($featured['image'] ?? $settings['image']) : null,'brand'=>$brand,'timezone'=>$zone,'date'=>$date,
            'hours'=>$hours[0]['intervals'] ?? [],'drafts'=>$drafts,'as_of'=>now($zone)->toIso8601String(),
            'sponsors'=>array_values(array_filter($settings['sponsors'],fn($s)=>(empty($s['starts_on']) || $s['starts_on']<=$date) && (empty($s['ends_on']) || $s['ends_on']>=$date)))];
    }
}
