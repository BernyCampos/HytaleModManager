<?php
namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\FileTransaction;
use HytaleTools\HytaleModManager\Domain\Failure;

class RecoveryTest extends TestCase
{
    public function test_english_only_release_normalizes_existing_language_setting(): void
    {
        $setting = \HytaleTools\HytaleModManager\Models\Setting::findOrFail(1);
        $setting->update(['options' => ['locale' => 'es']]);
        $this->assertSame('en', app(\HytaleTools\HytaleModManager\Services\Settings::class)->options()['locale']);
        $this->assertFileDoesNotExist(dirname(__DIR__).'/lang/es/messages.php');
    }

    public function test_manifest_matches_native_rc4_compatibility_check(): void
    {
        config(['app.version' => '1.0.0-rc.4']);
        $manifest = json_decode(file_get_contents(dirname(__DIR__).'/plugin.json'), true);
        $plugin = new \App\Models\Plugin();
        $plugin->forceFill(['panel_version' => $manifest['panel_version']]);
        $this->assertTrue($plugin->isCompatible());
        $plugin->panel_version = '1.0.0-rc.1';
        $this->assertFalse($plugin->isCompatible());
    }

    public function test_ambiguous_network_failure_after_move_can_be_reversed(): void
    {
        $server = $this->serverFixture();
        $files = $this->fakeFiles();
        $files->bytes[$server->id]['mods/old.jar'] = 'original';
        $files->failMove = 1;
        $files->afterMove = true;
        $operation = Operation::create(['server_id'=>$server->id,'user_id'=>$server->owner_id,'active_server'=>$server->id,'action'=>'update','status'=>'installing','plan'=>[],'journal'=>[]]);
        $transaction = app(FileTransaction::class);
        try {
            $transaction->move($operation,$server,'mods/old.jar','backup/old.jar',hash('sha256','original'),8);
            $this->fail('Expected network ambiguity');
        } catch (Failure) {
            $transaction->rollback($operation->fresh(),$server);
        }
        $this->assertSame('original',$files->bytes[$server->id]['mods/old.jar']);
        $this->assertSame([],$operation->fresh()->journal);
    }

    public function test_rollback_refuses_to_overwrite_external_change(): void
    {
        $server=$this->serverFixture(); $files=$this->fakeFiles();
        $files->bytes[$server->id]=['mods/old.jar'=>'external','backup/old.jar'=>'original'];
        $operation=Operation::create(['server_id'=>$server->id,'user_id'=>$server->owner_id,'action'=>'update','status'=>'recovery_required','plan'=>[],'journal'=>[['from'=>'mods/old.jar','to'=>'backup/old.jar','sha256'=>hash('sha256','original'),'size'=>8]]]);
        $this->expectExceptionMessage('recovery_required');
        app(FileTransaction::class)->rollback($operation,$server);
    }

    public function test_native_filament_class_and_blade_compile(): void
    {
        $plugin=new \HytaleTools\HytaleModManager\HytaleModManagerPlugin();
        $this->assertSame('hytale-mod-manager',$plugin->getId());
        $plugin->register(\Filament\Panel::make()->id('server'));
        $this->assertNotEmpty($plugin->getSettingsForm());
        $blade=app('blade.compiler')->compileString(file_get_contents(dirname(__DIR__).'/resources/views/mods.blade.php'));
        $path=tempnam(sys_get_temp_dir(),'hmm-blade-').'.php';
        file_put_contents($path,$blade);
        try {
            $output=[]; $status=0;
            exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($path),$output,$status);
            $this->assertSame(0,$status,implode("\n",$output));
        } finally { unlink($path); }
    }
}
