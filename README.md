<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/banner-dark.svg">
  <img src=".github/assets/banner-light.svg" width="880" alt="pam-native-media: Inspect, transcode, resize and capture media natively, without loading whole files into PHP.">
</picture>

**Inspect and prepare media without loading whole files into PHP.**<br>
Metadata, an EXIF-aware image pipeline, upload-ready video transcoding, batched thumbnails and an embedded camera, through native codecs with sandboxed paths and bounded results.

[![Packagist](https://img.shields.io/packagist/v/pushinbr/pam-native-media?label=packagist&color=f53003)](https://packagist.org/packages/pushinbr/pam-native-media)
[![Latest release](https://img.shields.io/github/v/release/push-in/pam-native-media?label=release&color=e3a008)](https://github.com/push-in/pam-native-media/releases/latest)
![PHP 8.5](https://img.shields.io/badge/php-8.5-777bb4)
[![CI](https://img.shields.io/github/actions/workflow/status/push-in/pam-native-media/ci.yml?branch=main&label=ci)](https://github.com/push-in/pam-native-media/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/push-in/pam-native-media?color=1f6feb)](LICENSE)

[Install](#install) · [Quick example](#quick-example) · [Platforms](#platform-support) · [Permissions](#requirements) · [Docs](#docs) · [Issues](https://github.com/push-in/pam-native-media/issues)

</div>

<a id="install"></a>
## <picture><img src=".github/assets/icons/terminal.svg" width="22" height="22" alt=""></picture> Install

Inside a PAM Native project, add only this capability:

```sh
pam composer require pushinbr/pam-native-media
pam doctor --fix
```

Composer resolves the package and updates the normal `composer.json` and `composer.lock`; `pam doctor --fix` refreshes the generated native integration. The package is a PAM Native plugin (module `media`, view `media.camera`); nothing is added to `pam-native.json`. Use `pam packages` to inspect availability. New to PAM? Follow the [five-minute PAM Native setup](https://pamphp.com/native/overview/) once (`pam init my-app --template native`).

<a id="quick-example"></a>
## <picture><img src=".github/assets/icons/code.svg" width="22" height="22" alt=""></picture> Quick example

```php
use Pam\Native\Media\{ImageFormat, ImageResult, Media, ResizeMode, TranscodeResult, VideoPreset};

// Upload-ready MP4 (H.264 Main / AAC-LC, bounded size, 2 s keyframes, fast start)
$task = Media::transcode('captures/clip.mov')
    ->to('outbox/clip.mp4')
    ->preset(VideoPreset::Chat720p)
    ->fastStart()
    ->progress(fn (float $p) => $this->encoding = $p)
    ->run(
        fn (TranscodeResult $video) => $this->send($video->path),
        fn (string $error) => $this->fail($error),
    );
// $task->cancel();

// Image pipeline: EXIF orientation first, then operations in call order
Media::image('captures/photo.jpg')
    ->resize(1920, 1920, ResizeMode::Contain)
    ->onlyScaleDown()
    ->format(ImageFormat::Webp, 82)
    ->save('outbox/photo.webp', fn (ImageResult $image) => $this->send($image->path));
```

Paths are relative to the PAM file sandbox; PHP never holds pixel data and outputs are written atomically. Full walk-through (presets, thumbnails, the 0.3 API, platform notes): [docs/usage.md](docs/usage.md). Embedded camera: [docs/camera.md](docs/camera.md). A production example: [docs/zechat-example.md](docs/zechat-example.md). A runnable one-screen app: [`example/`](example).

<a id="platform-support"></a>
## <picture><img src=".github/assets/icons/grid.svg" width="22" height="22" alt=""></picture> Platform support

| Platform | Support | Notes |
| --- | --- | --- |
| Android | API 24+ | Media3 Transformer 1.10.1, CameraX 1.6.1, ExifInterface 1.4.2 |
| iOS | 15.0+ | AVFoundation, ImageIO, Photos; transcode and image pipeline since 0.5, not yet validated on a device |
| PAM Native | 1.53.1 to < 2.0.0 | From `pam-native.plugin.json`; PHP 8.5+ |

<a id="requirements"></a>
## <picture><img src=".github/assets/icons/shield.svg" width="22" height="22" alt=""></picture> Permissions and requirements

| Platform | Declared by the plugin |
| --- | --- |
| Android | `CAMERA`, `RECORD_AUDIO`, `WRITE_EXTERNAL_STORAGE` (all `android.permission.*`; the PAM CLI caps `WRITE_EXTERNAL_STORAGE` at Android 9, `maxSdkVersion="28"`, for `MediaLibrary::save()`) |
| iOS | `NSCameraUsageDescription` ("Capture photos and videos."), `NSMicrophoneUsageDescription` ("Record audio with videos.") |

Only `CameraView` uses the camera and microphone: request `PermissionKind::Camera`/`Microphone` before enabling the view. Other plugins that declare the same iOS keys (`pam-native-webrtc`, `pam-native-camera`) use the same strings, because the CLI rejects conflicting values.

The plugin declares no permission to read the gallery. Camera, transcoding, the image pipeline, thumbnails of app files, view capture and `MediaLibrary::save()` work without one.

<a id="gallery-access"></a>
### Gallery access (`MediaLibrary`)

Google Play's [photo and video permissions policy](https://support.google.com/googleplay/android-developer/answer/14115180) allows an app that targets Android 13 or later to declare `READ_MEDIA_IMAGES` or `READ_MEDIA_VIDEO` only when broad access to the user's photos or videos is a core function of the app, and the app sends a declaration in the Play Console. Google may remove an app that breaks the rule. An app that only lets the user pick a photo or a video uses the core `Files::pick()` / `Files::pickMany()` instead: the system photo picker needs no permission.

An app whose core function is its own gallery (`MediaLibrary::assets()`, `albums()` and `thumbnail()`) adds these lines to `android.permissions` in its `pam-native.json`:

```json
{
    "android": {
        "permissions": [
            "android.permission.READ_MEDIA_IMAGES",
            "android.permission.READ_MEDIA_VIDEO",
            "android.permission.READ_MEDIA_VISUAL_USER_SELECTED",
            "android.permission.READ_EXTERNAL_STORAGE"
        ]
    }
}
```

- `READ_MEDIA_IMAGES` and `READ_MEDIA_VIDEO` (Android 13+): declare only the kinds the gallery lists. With `READ_MEDIA_IMAGES` alone, the app lists `MediaPickerType::Image`.
- `READ_MEDIA_VISUAL_USER_SELECTED` (Android 14+): lets the user share only some photos, and `MediaLibrary::refreshLimitedSelection()` change that selection.
- `READ_EXTERNAL_STORAGE` (Android 12 and older): the PAM CLI declares it with `maxSdkVersion="32"`, so newer Android versions never see it.
- On Google Play, send the declaration (see [Publishing your app](https://pamphp.com/native/app-store-submission/)).

Then request `PermissionKind::Photos` before listing. Without the lines, Android shows no dialog and the request answers `Blocked`, and `MediaLibrary` fails with a configuration error that names them. The error reaches the `failure` closure, or a `RuntimeException` without one:

```text
MediaLibrary needs android.permission.READ_MEDIA_IMAGES and android.permission.READ_MEDIA_VIDEO: add them to "android.permissions" in pam-native.json, with android.permission.READ_EXTERNAL_STORAGE for Android 12 and older
```

A call for a kind the app does not declare (`MediaPickerType::Video` with only `READ_MEDIA_IMAGES`) fails the same way instead of returning an empty page. On iOS nothing changes: set `NSPhotoLibraryUsageDescription` in `ios.usageDescriptions`.

<a id="upgrading"></a>
## <picture><img src=".github/assets/icons/layers.svg" width="22" height="22" alt=""></picture> Upgrading to 0.8

1. The plugin no longer declares `READ_MEDIA_IMAGES`, `READ_MEDIA_VIDEO`, `READ_MEDIA_VISUAL_USER_SELECTED` and `READ_EXTERNAL_STORAGE`. An app that uses it for the camera, transcoding, images, thumbnails of its own files, view capture or saving to the gallery needs no change, and its Android build loses those four permissions.
2. An app that lists the gallery with `MediaLibrary` adds the lines from [Gallery access](#gallery-access) to `pam-native.json`, and on Google Play sends the declaration.
3. Without them, `MediaLibrary` fails with the configuration error above instead of reading the gallery.
4. An app that only lets the user pick photos or videos can drop its `MediaLibrary` grid for `Files::pick()` / `Files::pickMany()` from the core, and needs no permission.

Android dependencies: CameraX `1.6.1` (`camera-camera2`, `camera-lifecycle`, `camera-view`, `camera-video`), Media3 `1.10.1` (`media3-common`, `media3-effect`, `media3-transformer`) and ExifInterface `1.4.2`. iOS frameworks: `AVFoundation`, `CoreGraphics`, `CoreMedia`, `CoreVideo`, `ImageIO`, `UniformTypeIdentifiers`, `Photos`, `UIKit`.

<a id="what-you-can-build"></a>
## <picture><img src=".github/assets/icons/sparkle.svg" width="22" height="22" alt=""></picture> What you can build

- Attachment pickers: the core `Files::pick()` / `Files::pickMany()` open the system photo picker without a permission; this plugin prepares what the user picked
- A custom gallery grid with `MediaLibrary`, when the gallery is a core function of the app ([Gallery access](#gallery-access))
- Upload preparation and validation
- Fast thumbnail pipelines for local media libraries

| | |
| --- | --- |
| **Best for** | A focused capability you can add to any PAM Native application |
| **Native path** | MediaMetadataRetriever · Media3 · CameraX · AVFoundation |
| **Application model** | Composer package + generated native integration |
| **Design rule** | Independent module; no feed, vertical or application template bundled |

<a id="capabilities"></a>
## <picture><img src=".github/assets/icons/image.svg" width="22" height="22" alt=""></picture> Capabilities

- `Media::transcode()`: H.264/AAC MP4 with presets `Compact480p`, `Chat720p`, `Chat1080p`, `Adaptive`, bitrate cap, fast start, progress and cancellation
- `Media::image()`: EXIF-oriented resize, crop, rotate, flip and JPEG/PNG/WebP encoding, plus `probe()`
- `Media::thumbnails()`: 1 to 100 thumbnails in one native call (sandbox paths or HTTPS video URLs)
- `(new Media())->probe()` / `thumbnail()`: the unchanged 0.3 API
- `CameraView`: lifecycle-aware embedded camera with revision-based photo/video capture, flash and torch, recording zoom ramps, pinch zoom, double-tap lens flip and Android tap to focus
- `MediaLibrary` (gallery assets, albums, thumbnails, save; reading needs the app's [gallery lines](#gallery-access) on Android) and `ViewCapture` (capture a mounted view to an image)
- Stable cross-plugin entry points (`dev.pam.media.MediaTranscoding` on the JVM, `PamMediaTranscoding` on iOS) used by `pushinbr/pam-native-background-transfer`

Full API: [docs/api-reference.md](docs/api-reference.md).

<a id="production-rules"></a>
## <picture><img src=".github/assets/icons/shield.svg" width="22" height="22" alt=""></picture> Production checklist

- Request camera and microphone permissions before enabling capture.
- Move or upload captures using their sandbox-relative `FileReference`.
- Bound recording duration, thumbnail dimensions and retained media.
- Run `pam doctor`, `pam test` and a signed release build on every supported platform.
- Exercise denial, cancellation, backgrounding, process restart and offline behavior before release.

<a id="troubleshooting"></a>
## <picture><img src=".github/assets/icons/bug.svg" width="22" height="22" alt=""></picture> Troubleshooting

- **A path is rejected:** use app-relative paths and never absolute/traversal paths.
- **Preview works but capture fails:** verify permissions and available device storage.
- **Combined streams fail on a device:** enable only the outputs required by the selected mode.
- **Native integration is stale:** run `pam doctor --fix`, rebuild the native host and inspect the first reported diagnostic.

<a id="compatibility"></a>
## <picture><img src=".github/assets/icons/layers.svg" width="22" height="22" alt=""></picture> Compatibility

| `pushinbr/pam-native-media` | `pushinbr/pam-native` | Android | iOS |
| --- | --- | --- | --- |
| 0.8.x (current manifest) | `>=1.53.1 <2.0.0` | API 24+ | 15+ (gallery permissions declared by the app) |
| 0.7.4 | `>=1.53.1 <2.0.0` | API 24+ | 15+ |
| 0.7.0 to 0.7.3 | `>=1.46.0 <2.0.0` | API 26+ | 15+ |
| 0.5.x | `>=1.0.35 <2.0.0` (tested with 1.14.x) | API 26+ | 15+ (transcode, image pipeline, batches) |
| 0.4.x | `>=1.0.35 <2.0.0` | API 26+ | Probe, thumbnails and camera only |

**Core extraction (1.46):** requires `pushinbr/pam-native` ^1.46. The core keeps deprecated PHP aliases through 1.46; they are removed in 1.47. Native wire contracts are retained. Swift compilation and device QA remain pending.

Platform SDKs, credentials, entitlements, physical hardware and store configuration remain application responsibilities.

<a id="tests"></a>
## <picture><img src=".github/assets/icons/flask.svg" width="22" height="22" alt=""></picture> Tests

`pam composer test` runs the PHP contract suite. Android JVM tests (`android/src/test`: resize geometry, fast-start rewriting, options, recording and gesture zoom math, gallery permissions) and instrumented tests (`android/src/androidTest`: EXIF pipeline, thumbnails, Media3 transcode, cross-plugin entry point, `MediaLibrary` with and without the gallery lines) run from the standalone Gradle harness in `android/`, against the `plugin-api` of a PAM Native checkout or of the Composer install:

```bash
composer update
vendor/pushinbr/pam-native/android/gradlew -p android -PpamNativeAndroid="$PWD/vendor/pushinbr/pam-native/android" \
  assembleDebug testDebugUnitTest lintDebug
# with an emulator or device attached:
vendor/pushinbr/pam-native/android/gradlew -p android -PpamNativeAndroid="$PWD/vendor/pushinbr/pam-native/android" connectedDebugAndroidTest
```

On macOS, run the focused sizing and sandbox checks with `swiftc ios/Sources/MediaThumbnailSizing.swift ios/Sources/MediaSandboxPath.swift tests/ios-thumbnail/main.swift -o /tmp/pam-media-ios-check && /tmp/pam-media-ios-check`.

<a id="docs"></a>
## <picture><img src=".github/assets/icons/book.svg" width="22" height="22" alt=""></picture> Docs

- [Usage: transcoding, images and thumbnails](docs/usage.md)
- [Embedded camera](docs/camera.md)
- [API reference](docs/api-reference.md)
- [A real example: Zé Chat](docs/zechat-example.md)
- [Runnable demo app](example/README.md)
- [PAM Native overview](https://pamphp.com/native/overview/)
- [Plugin and native capability model](https://pamphp.com/native/plugins/)
- [Changelog](CHANGELOG.md)
- [Report an issue](https://github.com/push-in/pam-native-media/issues): security vulnerabilities go through the repository security policy or GitHub private vulnerability reporting, not a public issue

<a id="pam-ecosystem"></a>
## <picture><img src=".github/assets/icons/plug.svg" width="22" height="22" alt=""></picture> Part of the PAM ecosystem

<p align="center"><picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/pam-wordmark-dark.svg">
  <img src=".github/assets/pam-wordmark-light.svg" height="56" alt="PAM">
</picture></p>

PAM runs PHP natively on servers, desktops and phones. This repository is one piece of it.

| [**PAM**](https://github.com/push-in/pam) | [**PAM Desktop**](https://github.com/push-in/pam-desktop) | [**PAM Native**](https://github.com/push-in/pam-native) | [**Ecosystem**](https://github.com/push-in/pam#ecosystem) |
| --- | --- | --- | --- |
| the runtime and CLI | native desktop apps in PHP | native Android and iOS apps in PHP | every official package and plugin |

<sub>Docs: [pamphp.com](https://pamphp.com/introduction/) · [Issues](https://github.com/push-in/pam-native-media/issues)</sub>

<p align="center"><sub><a href="LICENSE">Apache License 2.0</a> · Made in Brazil by Pushin</sub></p>
