<?php
namespace Tests\Feature;
use App\ClubUnio\Services\MobileReleaseCatalog;
use Tests\TestCase;
final class MobileReleaseCatalogTest extends TestCase {
    private function release():array {return ['package'=>'com.clubunio.app','platform'=>'android','version'=>'2.1.0','build'=>20,'url'=>'https://play.google.com/store/apps/details?id=com.clubunio.app'];}
    public function test_explicit_package_bound_release_and_allowlisted_fields():void {
        config(['clubunio-mobile-releases.entries'=>[$this->release()+['secret'=>'private']]]);
        $this->assertSame([$this->release()],app(MobileReleaseCatalog::class)->publicEntries());
    }
    public function test_invalid_links_and_ambiguous_catalog_fail_closed():void {
        foreach(['https://example.invalid/update','https://play.google.com/store/apps/details?id=other.app','https://user@play.google.com/store/apps/details?id=com.clubunio.app'] as $url){
            config(['clubunio-mobile-releases.entries'=>[array_replace($this->release(),['url'=>$url])]]);
            $this->assertSame([],app(MobileReleaseCatalog::class)->publicEntries());
        }
        config(['clubunio-mobile-releases.entries'=>[$this->release(),$this->release()]]);
        $this->assertSame([],app(MobileReleaseCatalog::class)->publicEntries());
    }
    public function test_ios_and_custom_build_entries_are_independent():void {
        $ios=array_replace($this->release(),['platform'=>'ios','package'=>'com.svs.test','url'=>'https://testflight.apple.com/join/Example1']);
        config(['clubunio-mobile-releases.entries'=>[$this->release(),$ios]]);
        $this->assertCount(2,app(MobileReleaseCatalog::class)->publicEntries());
    }
}
