<?php
declare(strict_types=1);
$packageAutoload=dirname(__DIR__).'/vendor/autoload.php';if(is_file($packageAutoload))require$packageAutoload;
$roots=['Pam\\Native\\Media\\'=>dirname(__DIR__).'/src/','Pam\\Native\\Testing\\'=>dirname(__DIR__,2).'/pam-native-testing/src/','Pam\\Native\\'=>dirname(__DIR__,2).'/../pam-native/packages/native/src/'];spl_autoload_register(static function(string $c)use($roots):void{foreach($roots as$p=>$r)if(str_starts_with($c,$p)){$f=$r.str_replace('\\','/',substr($c,strlen($p))).'.php';if(is_file($f))require$f;return;}});
use Pam\Native\Internal\Wire;use Pam\Native\Media\CameraEventKind;use Pam\Native\Media\CameraFacing;use Pam\Native\Media\CameraFlashMode;use Pam\Native\Media\CameraMode;use Pam\Native\Media\CameraView;use Pam\Native\Media\Media;use Pam\Native\Media\MediaKind;use Pam\Native\Media\ThumbnailFormat;use Pam\Native\Testing\NativeTestHarness;use Pam\Native\Media\MediaLibrary;use Pam\Native\MediaPickerType;use Pam\Native\Diagnostics\ErrorReporter;
$tests=[];$test=static function(string$n,Closure$f)use(&$tests):void{$tests[$n]=$f;};
$test('maps typed probe metadata',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','probe',['kind'=>3,'mimeType'=>'video/mp4','bytes'=>2048,'width'=>1920,'height'=>1080,'durationMillis'=>3200,'orientationDegrees'=>0]);$info=null;(new Media())->probe('media/a.mp4',static function($v)use(&$info):void{$info=$v;});if($info?->kind!==MediaKind::Video||$info->durationMillis!==3200)throw new RuntimeException('metadata mismatch');NativeTestHarness::uninstall();});
$test('sends thumbnail policies as integer contract',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','thumbnail',['path'=>'thumbs/a.jpg']);$path=null;(new Media())->thumbnail('media/a.mp4','thumbs/a.jpg',640,360,static function($v)use(&$path):void{$path=$v;});$payload=Wire::decodeMap($fake->lastCall()->payload);if($path!=='thumbs/a.jpg'||$payload['format']!==1||$payload['quality']!==85)throw new RuntimeException('thumbnail contract mismatch');NativeTestHarness::uninstall();});
$test('rejects absolute paths and unsafe dimensions',static function():void{try{(new Media())->thumbnail('/tmp/a','b',0,100,static function():void{});throw new RuntimeException('unsafe input accepted');}catch(InvalidArgumentException){}});
$test('builds typed camera command revisions',static function():void{$element=CameraView::make()->facing(CameraFacing::Front)->mode(CameraMode::Video)->flash(CameraFlashMode::Auto)->captureRevision(2)->recordRevision(3)->stopRevision(4)->maxDuration(30)->audio()->toElement();if(!$element instanceof Pam\Native\Element)throw new RuntimeException('camera is not renderable');});
$test('camera coded variants are sequential integers',static function():void{foreach([CameraFacing::cases(),CameraMode::cases(),CameraFlashMode::cases(),CameraEventKind::cases()]as$cases){$values=array_map(static fn($case)=>$case->value,$cases);if($values!==range(1,count($values)))throw new RuntimeException('camera enum is not sequential');}});
$test('camera captures use renderer-safe sandbox paths',static function():void{$root=dirname(__DIR__);$android=file_get_contents($root.'/android/src/main/kotlin/dev/pam/media/CameraViewFactory.kt');$ios=file_get_contents($root.'/ios/Sources/CameraViewFactory.swift');if(!is_string($android)||!str_contains($android,'pam-files/captures')||!str_contains($android,'path=capturePath(file)'))throw new RuntimeException('Android camera capture escaped the PAM file sandbox');if(!is_string($ios)||!str_contains($ios,'pam-files/captures')||!str_contains($ios,'"captures/\(url.lastPathComponent)"'))throw new RuntimeException('iOS camera capture escaped the PAM file sandbox');});

$test('photo-video mode binds photo and video outputs on both platforms',static function():void{if(CameraMode::PhotoVideo->value!==3)throw new RuntimeException('PhotoVideo contract changed');$root=dirname(__DIR__);$android=(string)file_get_contents($root.'/android/src/main/kotlin/dev/pam/media/CameraViewFactory.kt');$ios=(string)file_get_contents($root.'/ios/Sources/CameraViewFactory.swift');if(!str_contains($android,'coerceIn(1, 3)')||!str_contains($android,'bindToLifecycle(owner, selector, previewUseCase, photo, video)'))throw new RuntimeException('Android PhotoVideo does not bind both outputs');if(!str_contains($ios,'min(3,v.integer("mode",1))')||!str_contains($ios,'if mode != 2{guard session.canAddOutput(photos)')||!str_contains($ios,'session.outputs.contains(movies)'))throw new RuntimeException('iOS PhotoVideo does not bind both outputs');});
$test('serializes a transcode and long-polls progress to the result',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','transcodeStart',['task'=>4]);$fake->succeed('media','transcodeNext',['state'=>1,'progress'=>0.5]);$fake->succeed('media','transcodeNext',['state'=>2,'path'=>'outbox/a.mp4','mimeType'=>'video/mp4','width'=>720,'height'=>1280,'durationMillis'=>9000,'bytes'=>1000,'bitrate'=>888,'fastStart'=>true]);$progress=[];$result=null;$start=null;$task=Media::transcode('captures/a.mov')->to('outbox/a.mp4')->preset(Pam\Native\Media\VideoPreset::Chat720p)->maxBitrate(1_200_000)->fastStart()->progress(static function(float $p)use(&$progress):void{$progress[]=$p;})->run(static function(Pam\Native\Media\TranscodeResult $r)use(&$result):void{$result=$r;});$start=Wire::decodeMap($fake->calls()[0]->payload);$options=json_decode($start['options'],true);if($options!==['preset'=>2,'maxBitrate'=>1200000,'fastStart'=>true,'audio'=>true]||$start['source']!=='captures/a.mov')throw new RuntimeException('transcode contract mismatch');if($progress!==[0.5]||$result?->width!==720||!$result->fastStart||!$task->finished())throw new RuntimeException('transcode result mismatch');$fake->assertSatisfied();NativeTestHarness::uninstall();});
$test('reports transcode failures and requires a destination',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','transcodeStart',['task'=>1]);$fake->succeed('media','transcodeNext',['state'=>3,'message'=>'No video track']);$error=null;Media::transcode('a.mp4')->to('b.mp4')->run(static fn()=>null,static function(string $m)use(&$error):void{$error=$m;});if($error!=='No video track')throw new RuntimeException('failure not reported');NativeTestHarness::uninstall();try{Media::transcode('a.mp4')->run(static fn()=>null);throw new RuntimeException('missing destination accepted');}catch(LogicException $e){if($e instanceof RuntimeException)throw $e;}});
$test('serializes ordered image operations',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','imageProcess',['path'=>'out/a.webp','width'=>320,'height'=>240,'bytes'=>99,'mimeType'=>'image/webp']);$result=null;Media::image('in/a.jpg')->crop(10,20,640,480)->resize(320,0,Pam\Native\Media\ResizeMode::Cover)->onlyScaleDown()->rotate(-90)->flip(Pam\Native\Media\FlipDirection::Vertical)->format(Pam\Native\Media\ImageFormat::Webp,70)->save('out/a.webp',static function(Pam\Native\Media\ImageResult $r)use(&$result):void{$result=$r;});$p=Wire::decodeMap($fake->lastCall()->payload);$ops=json_decode($p['operations'],true);if($ops!==[['op'=>'crop','x'=>10,'y'=>20,'width'=>640,'height'=>480],['op'=>'resize','width'=>320,'height'=>0,'mode'=>2],['op'=>'rotate','degrees'=>270],['op'=>'flip','direction'=>2]]||$p['onlyScaleDown']!==true||$p['format']!==3||$p['quality']!==70)throw new RuntimeException('image contract mismatch');if($result?->mimeType!=='image/webp')throw new RuntimeException('image result mismatch');NativeTestHarness::uninstall();});
$test('probes images with EXIF orientation',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','imageProbe',['width'=>3000,'height'=>4000,'storedWidth'=>4000,'storedHeight'=>3000,'orientation'=>6,'mimeType'=>'image/jpeg','bytes'=>5]);$info=null;Media::image('in/a.jpg')->probe(static function($v)use(&$info):void{$info=$v;});if($info?->orientation!==Pam\Native\Media\ExifOrientation::Rotate90||$info->orientation->degrees()!==90||!$info->orientation->swapsDimensions()||$info->width!==3000)throw new RuntimeException('probe mismatch');NativeTestHarness::uninstall();});
$test('batches thumbnails preserving order and per-item errors',static function():void{$fake=NativeTestHarness::install();$fake->succeed('media','thumbnails',['results'=>json_encode([['path'=>'t/1.jpg','width'=>320,'height'=>180],['error'=>'Video frame unavailable']])]);$rows=null;Media::thumbnails([Pam\Native\Media\Thumbnail::make('v/1.mp4','t/1.jpg')->size(320,320)->at(1500),Pam\Native\Media\Thumbnail::make('https://cdn.example.test/2.mp4','t/2.jpg')->format(ThumbnailFormat::Webp,60)],static function(array $r)use(&$rows):void{$rows=$r;});$items=json_decode(Wire::decodeMap($fake->lastCall()->payload)['items'],true);if($items[0]['timeMillis']!==1500||$items[1]['format']!==3||$items[1]['source']!=='https://cdn.example.test/2.mp4')throw new RuntimeException('batch contract mismatch');if(!$rows[0]->succeeded()||$rows[1]->succeeded()||$rows[1]->error!=='Video frame unavailable'||$rows[1]->source!=='https://cdn.example.test/2.mp4')throw new RuntimeException('batch result mismatch');NativeTestHarness::uninstall();});
$test('rejects unsafe image and transcode input',static function():void{$cases=[static fn()=>Media::image('/etc/a.jpg'),static fn()=>Media::image('a/../b.jpg'),static fn()=>Media::image('a.jpg')->rotate(45),static fn()=>Media::image('a.jpg')->resize(0,0),static fn()=>Media::image('a.jpg')->format(Pam\Native\Media\ImageFormat::Jpeg,0),static fn()=>Media::transcode('a.mp4')->to('a.mp4'),static fn()=>Media::transcode('a.mp4')->maxBitrate(10),static fn()=>Pam\Native\Media\Thumbnail::make('http://x.test/a.mp4','t.jpg'),static fn()=>Media::thumbnails([],static fn()=>null)];foreach($cases as$i=>$case){try{$case();throw new RuntimeException("unsafe case $i accepted");}catch(InvalidArgumentException){}}});
$test('new coded variants are sequential and match the IDL',static function():void{$idl=json_decode((string)file_get_contents(dirname(__DIR__).'/pam-native.idl.json'),true,16,JSON_THROW_ON_ERROR);foreach($idl['enums'] as $name=>$cases){$class='Pam\\Native\\Media\\'.$name;$actual=[];foreach($class::cases() as $case)$actual[$case->name]=$case->value;if($actual!==$cases)throw new RuntimeException("$name differs from IDL");if(array_values($cases)!==range(1,count($cases)))throw new RuntimeException("$name is not sequential");}});
$test('android media resolves the PAM file sandbox and keeps the transcode entry point',static function():void{$root=dirname(__DIR__);$module=(string)file_get_contents($root.'/android/src/main/kotlin/dev/pam/media/MediaModule.kt');$rules=(string)file_get_contents($root.'/android/consumer-rules.pro');if(!str_contains($module,'File(this.context.filesDir, "pam-files")'))throw new RuntimeException('media module does not use the pam-files sandbox');if(!str_contains($rules,'dev.pam.media.MediaTranscoding'))throw new RuntimeException('transcode entry point is not kept');});
$test('recording zoom is optional, immutable and encoded as native view properties', static function (): void {
    $camera = CameraView::make();
    $zoomed = $camera->recordingZoom(2.8)->maxDuration(3);
    $properties = static fn (CameraView $view): array => Wire::decodeMap(
        $view->toElement()->properties()[Pam\Native\PropKey::HostProperties->value]->bytes,
    );
    $defaults = $properties($camera);
    $active = $properties($zoomed);
    if ($defaults['zoomTarget'] !== 1.0 || $defaults['zoomDurationMillis'] !== 0) {
        throw new RuntimeException('Default camera started an animation or the builder mutated');
    }
    if ($active['zoomTarget'] !== 2.8 || $active['zoomDurationMillis'] !== 1600 || $active['maxDurationSeconds'] !== 3) {
        throw new RuntimeException('Native recording zoom contract mismatch');
    }
    if ($properties($zoomed->recordingZoom(2.8, 0))['zoomDurationMillis'] !== 0) {
        throw new RuntimeException('Zero duration must disable the animation');
    }
});
$test('recording zoom rejects invalid native animation parameters', static function (): void {
    foreach ([[NAN, 1600], [INF, 1600], [0.5, 1600], [2.8, -1], [2.8, 600001]] as [$target, $duration]) {
        try {
            CameraView::make()->recordingZoom($target, $duration);
            throw new RuntimeException('Invalid recording zoom was accepted');
        } catch (InvalidArgumentException) {
        }
    }
});
$test('gesture zoom properties default off and encode as native view properties', static function (): void {
    $properties = static fn (CameraView $view): array => Wire::decodeMap(
        $view->toElement()->properties()[Pam\Native\PropKey::HostProperties->value]->bytes,
    );
    $camera = CameraView::make();
    $defaults = $properties($camera);
    if ($defaults['pinchZoom'] !== false || $defaults['maxZoom'] !== 16.0 || $defaults['zoomResetRevision'] !== 0
        || $defaults['doubleTapFlip'] !== false || $defaults['doubleTapEvents'] !== false) {
        throw new RuntimeException('Gesture defaults changed or are not opt-in');
    }
    $active = $properties($camera->pinchZoom()->maxZoom(8.0)->zoomResetRevision(3)->doubleTapFlip()->doubleTapEvents()->recordingZoom(2.8));
    if ($active['pinchZoom'] !== true || $active['maxZoom'] !== 8.0 || $active['zoomResetRevision'] !== 3
        || $active['doubleTapFlip'] !== true || $active['doubleTapEvents'] !== true || $active['zoomTarget'] !== 2.8) {
        throw new RuntimeException('Gesture zoom contract mismatch');
    }
    if ($properties($camera)['pinchZoom'] !== false || $properties($camera->zoomResetRevision(-4))['zoomResetRevision'] !== 0) {
        throw new RuntimeException('Gesture builders mutated or accepted a negative revision');
    }
    foreach ([NAN, INF, 0.5, 0.0] as $invalid) {
        try {
            $camera->maxZoom($invalid);
            throw new RuntimeException('Invalid max zoom was accepted');
        } catch (InvalidArgumentException) {
        }
    }
});
$test('ready and double tap events decode the lens and zoom range', static function (): void {
    if (CameraEventKind::Ready->value !== 1 || CameraEventKind::Failure->value !== 6 || CameraEventKind::DoubleTap->value !== 7) {
        throw new RuntimeException('Camera event integers were renumbered');
    }
    $seen = [];
    $element = CameraView::make()->onEvent(static function (CameraEventKind $kind, ?Pam\Native\Media\CameraCapture $capture, string $message, ?Pam\Native\Media\CameraLens $lens = null) use (&$seen): void {
        $seen[] = [$kind, $capture, $lens];
    })->toElement();
    $emit = $element->events()[Pam\Native\EventKind::Native->value];
    $emit(Wire::map(['event' => 1, 'facing' => 2, 'minZoom' => 1.0, 'maxZoom' => 8.0]));
    $emit(Wire::map(['event' => 7, 'facing' => 1, 'minZoom' => 0.0, 'maxZoom' => 0.0]));
    $emit(Wire::map(['event' => 1]));
    $emit(Wire::map(['event' => 2, 'path' => 'captures/a.jpg', 'mimeType' => 'image/jpeg', 'facing' => 1, 'minZoom' => 1.0, 'maxZoom' => 8.0]));
    [$ready, $tap, $legacy, $captured] = $seen;
    if ($ready[0] !== CameraEventKind::Ready || $ready[2]?->facing !== CameraFacing::Front || $ready[2]->minZoom !== 1.0 || $ready[2]->maxZoom !== 8.0) {
        throw new RuntimeException('Ready lens mismatch');
    }
    if ($tap[0] !== CameraEventKind::DoubleTap || $tap[2]?->facing !== CameraFacing::Back || $tap[2]->maxZoom !== 0.0) {
        throw new RuntimeException('DoubleTap lens mismatch');
    }
    if ($legacy[2]?->facing !== CameraFacing::Back || $legacy[2]->maxZoom !== 0.0) {
        throw new RuntimeException('Ready from an older native host must still decode');
    }
    if ($captured[0] !== CameraEventKind::Captured || $captured[1]?->path !== 'captures/a.jpg' || $captured[2] !== null) {
        throw new RuntimeException('Capture events must not carry a lens');
    }
    $legacyHandler = CameraView::make()->onEvent(static function (CameraEventKind $kind, ?Pam\Native\Media\CameraCapture $capture, string $message): void {
    })->toElement()->events()[Pam\Native\EventKind::Native->value];
    $legacyHandler(Wire::map(['event' => 1, 'minZoom' => 1.0, 'maxZoom' => 8.0]));
});
$test('gesture zoom is wired on both platforms', static function (): void {
    $root = dirname(__DIR__);
    $android = (string) file_get_contents($root.'/android/src/main/kotlin/dev/pam/media/CameraViewFactory.kt');
    $ios = (string) file_get_contents($root.'/ios/Sources/CameraViewFactory.swift');
    foreach (['"pinchZoom"', '"maxZoom"', '"zoomResetRevision"', '"doubleTapFlip"', '"doubleTapEvents"', '"minZoom"'] as $key) {
        if (!str_contains($android, $key) || !str_contains($ios, $key)) {
            throw new RuntimeException("$key is not handled on both platforms");
        }
    }
    if (!str_contains($android, 'ScaleGestureDetector') || !str_contains($android, 'recordingZoom.cancel()') || !str_contains($android, 'clearTapDetector()')) {
        throw new RuntimeException('Android pinch does not take over the recording ramp or leaks detectors');
    }
    if (!str_contains($ios, 'UIPinchGestureRecognizer') || !str_contains($ios, 'removeGestureRecognizer') || !str_contains($ios, 'self.recordingZoom.cancel()')) {
        throw new RuntimeException('iOS pinch does not take over the recording ramp or detach recognizers');
    }
});
$test('Android focus builders are opt-in immutable and validate normalized points', static function (): void {
    $props = static fn (CameraView $v): array => Wire::decodeMap($v->toElement()->properties()[Pam\Native\PropKey::HostProperties->value]->bytes);
    $base = CameraView::make();
    $active = $props($base->tapToFocus()->focusAt(0.25, 0.75, 2));
    if ($props($base)['tapToFocus'] !== false || $props($base)['focusRevision'] !== 0 || $active['tapToFocus'] !== true
        || $active['focusX'] !== 0.25 || $active['focusY'] !== 0.75 || $active['focusRevision'] !== 2) {
        throw new RuntimeException('Focus wire contract mismatch or builder mutated');
    }
    foreach ([[NAN, 0.5, 1], [0.5, INF, 1], [-0.1, 0.5, 1], [0.5, 1.1, 1], [0.5, 0.5, 0]] as [$x, $y, $revision]) {
        try { $base->focusAt($x, $y, $revision); throw new RuntimeException('Invalid focus accepted'); }
        catch (InvalidArgumentException) {}
    }
    $props($base->focusAt(0.0, 1.0, 1));
});
$test('Ready exposes flash capabilities and legacy hosts remain compatible', static function (): void {
    $seen = [];
    $emit = CameraView::make()->onEvent(static function ($kind, $capture, $message, $lens) use (&$seen): void { $seen[] = $lens; })
        ->toElement()->events()[Pam\Native\EventKind::Native->value];
    $emit(Wire::map(['event'=>1, 'hasFlash'=>true, 'hasTorch'=>true, 'minZoom'=>0.5, 'maxZoom'=>8.0]));
    $emit(Wire::map(['event'=>1, 'hasFlash'=>false, 'minZoom'=>1.0, 'maxZoom'=>4.0]));
    $emit(Wire::map(['event'=>1]));
    if (!$seen[0]->hasFlash || $seen[0]->minZoom !== 0.5 || $seen[0]->maxZoom !== 8.0 || !$seen[0]->hasTorch || $seen[1]->hasFlash || $seen[1]->hasTorch || $seen[2]->hasFlash || $seen[2]->hasTorch) {
        throw new RuntimeException('Flash and zoom capabilities mismatch');
    }
    if ((new Pam\Native\Media\CameraLens(CameraFacing::Back, 1.0, 8.0))->hasFlash) throw new RuntimeException('Legacy lens construction changed');
});
$galleryPermissions = static function (string $text): array {
    preg_match_all('/android\.permission\.(?:READ_MEDIA_[A-Z_]+|READ_EXTERNAL_STORAGE)/', $text, $matches);
    $permissions = array_values(array_unique($matches[0]));
    sort($permissions);

    return $permissions;
};
$test('the plugin declares no gallery permission: apps that list the gallery opt in', static function (): void {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/pam-native.plugin.json'), true, flags: JSON_THROW_ON_ERROR);
    $permissions = $manifest['android']['permissions'];
    $expected = ['android.permission.CAMERA', 'android.permission.RECORD_AUDIO', 'android.permission.WRITE_EXTERNAL_STORAGE'];
    if ($permissions !== $expected) {
        throw new RuntimeException('Android permissions changed: '.implode(', ', $permissions));
    }
    // The Gradle harness lints with the permissions applications get.
    preg_match_all('/android:name="([^"]+)"/', (string) file_get_contents(dirname(__DIR__).'/android/src/main/AndroidManifest.xml'), $harness);
    if ($harness[1] !== $expected) {
        throw new RuntimeException('android/src/main/AndroidManifest.xml does not mirror pam-native.plugin.json');
    }
});
$test('the README lines are what MediaLibrary checks, and the instrumented tests run with them', static function () use ($galleryPermissions): void {
    $root = dirname(__DIR__);
    $readme = (string) file_get_contents($root.'/README.md');
    if (preg_match('/<a id="gallery-access"><\/a>.*?```json\n(.*?)```/s', $readme, $block) !== 1) {
        throw new RuntimeException('README has no gallery-access JSON block');
    }
    $lines = json_decode($block[1], true, flags: JSON_THROW_ON_ERROR)['android']['permissions'];
    sort($lines);
    $expected = [
        'android.permission.READ_EXTERNAL_STORAGE',
        'android.permission.READ_MEDIA_IMAGES',
        'android.permission.READ_MEDIA_VIDEO',
        'android.permission.READ_MEDIA_VISUAL_USER_SELECTED',
    ];
    if ($lines !== $expected) {
        throw new RuntimeException('README gallery lines: '.implode(', ', $lines));
    }
    $checked = $galleryPermissions(str_replace('Manifest.permission.', 'android.permission.', (string) file_get_contents($root.'/android/src/main/kotlin/dev/pam/media/MediaLibraryAccess.kt')));
    if (array_diff($checked, $lines) !== [] || $checked === []) {
        throw new RuntimeException('MediaLibrary checks a line the README does not give: '.implode(', ', array_diff($checked, $lines)));
    }
    if ($galleryPermissions((string) file_get_contents($root.'/android/src/androidTest/AndroidManifest.xml')) !== $lines) {
        throw new RuntimeException('The instrumented tests do not run as an app with the README lines');
    }
});
$test('the configuration error reaches PHP as the native module sends it', static function (): void {
    $error = 'MediaLibrary needs android.permission.READ_MEDIA_IMAGES and android.permission.READ_MEDIA_VIDEO: add them to "android.permissions" in pam-native.json, with android.permission.READ_EXTERNAL_STORAGE for Android 12 and older';
    $readme = (string) file_get_contents(dirname(__DIR__).'/README.md');
    if (!str_contains($readme, $error)) {
        throw new RuntimeException('README does not document the configuration error');
    }
    $fake = NativeTestHarness::install();
    try {
        $fake->fail('media-library', 'assets', $error);
        $seen = null;
        MediaLibrary::assets(MediaPickerType::Media, static function (): void {
            throw new RuntimeException('a page was delivered');
        }, failure: static function (string $message) use (&$seen): void {
            $seen = $message;
        });
        if ($seen !== $error) {
            throw new RuntimeException('failure closure got: '.var_export($seen, true));
        }
        // Without a failure closure the RuntimeException reaches the app's error reporter (the dev overlay).
        $reported = [];
        $subscription = ErrorReporter::listen(static function (Throwable $error) use (&$reported): void {
            $reported[] = $error;
        });
        $fake->fail('media-library', 'albums', $error);
        MediaLibrary::albums(MediaPickerType::Image, static function (): void {
            throw new LogicException('albums were delivered');
        });
        ErrorReporter::unsubscribe($subscription);
        if (count($reported) !== 1 || !$reported[0] instanceof RuntimeException || $reported[0]->getMessage() !== $error) {
            throw new RuntimeException('reported: '.implode(' | ', array_map(static fn (Throwable $e): string => $e::class.': '.$e->getMessage(), $reported)));
        }
        $fake->assertSatisfied();
    } finally {
        NativeTestHarness::uninstall();
    }
});
$failed=0;foreach($tests as$n=>$f){try{$f();fwrite(STDOUT,"PASS $n\n");}catch(Throwable$e){$failed++;fwrite(STDERR,"FAIL $n: {$e->getMessage()}\n");}}fwrite(STDOUT,count($tests)." tests, $failed failures\n");exit($failed?1:0);
