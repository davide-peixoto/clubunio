<?php
namespace Tests\Unit;
use Tests\TestCase;
class PlatformMonitoringEnvironmentTest extends TestCase
{
    public function test_each_instance_defaults_only_enable_its_own_source(): void
    {
        $repository=\Illuminate\Support\Env::getRepository();$keys=['CLUBUNIO_MONITORING_ENVIRONMENT','CLUBUNIO_MONITORING_LOCAL_SOURCE','CLUBUNIO_MONITORING_DATABASE'];$before=[];
        foreach($keys as$key){$before[$key]=$repository->get($key);$repository->clear($key);}
        try{
            foreach(['dev','stage','prod']as$environment){
                $repository->set('CLUBUNIO_MONITORING_ENVIRONMENT',$environment);
                $config=require config_path('clubunio-monitoring.php');
                self::assertSame($environment,$config['environment']);self::assertSame($environment.'-local',$config['local_source']);
                self::assertSame('clubunio_'.$environment,$config['database']);
                foreach(['dev','stage','prod']as$source)self::assertSame($environment===$source,$config['sources'][$source.'-local']['enabled']);
            }
        }finally{foreach($before as$key=>$value){if($value===null)$repository->clear($key);else$repository->set($key,$value);}}
    }
}
