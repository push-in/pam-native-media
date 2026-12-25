# Changelog

## Unreleased

### Security

- iOS: `MediaLibrary::save()` resolves symlinks before handing the file to Photos, like the rest of the plugin on iOS
  and Android already did. A symlink inside the private files that pointed outside them (for example one extracted
  from a third-party archive) used to pass the check, and the file it pointed to was added to the user's photo
  library. The path now also follows the Android rules: no `.` or `..` components, and a directory is refused.

### Changed

- Android: CameraX 1.6.1 → 1.7.0 (`camera-camera2`, `camera-lifecycle`, `camera-view`,
  `camera-video`), together with `pushinbr/pam-native-camera` and `pushinbr/pam-native-scanner`, so
  an app that installs more than one of them runs the CameraX version each was tested with. No code
  change.

## 0.8.0 - 2026-12-10

### Changed

- Android: the plugin no longer declares `READ_MEDIA_IMAGES`, `READ_MEDIA_VIDEO`, `READ_MEDIA_VISUAL_USER_SELECTED`
  and `READ_EXTERNAL_STORAGE`. Google Play's photo and video permissions policy lets an app targeting Android 13+
  declare `READ_MEDIA_IMAGES` or `READ_MEDIA_VIDEO` only when broad gallery access is its core function, and the
  plugin put them in every app that installed it, including apps that only use the camera, transcoding or
  `MediaLibrary::save()`. It keeps `CAMERA`, `RECORD_AUDIO` and `WRITE_EXTERNAL_STORAGE` (capped at Android 9 by the
  PAM CLI).
- Android: `MediaLibrary::assets()`, `albums()` and `thumbnail()` in an app that does not declare the gallery lines
  fail with a configuration error that names them (`MediaLibrary needs android.permission.READ_MEDIA_IMAGES and ...`),
  and so does a call for a kind the app does not declare (`MediaPickerType::Video` with only `READ_MEDIA_IMAGES`),
  instead of an empty page.
- The Android module has a standalone Gradle harness (`android/`) for compiling, linting and its JVM and instrumented
  tests; `MediaLibraryInstrumentedTest` lists an image the app saved and checks the configuration errors.

### Upgrading

1. An app that lists the gallery with `MediaLibrary` adds `android.permission.READ_MEDIA_IMAGES`,
   `android.permission.READ_MEDIA_VIDEO`, `android.permission.READ_MEDIA_VISUAL_USER_SELECTED` and
   `android.permission.READ_EXTERNAL_STORAGE` (only the kinds it lists) to `android.permissions` in its
   `pam-native.json`, and on Google Play sends the declaration. See "Gallery access" in the README.
2. An app that only lets the user pick photos or videos can use the core `Files::pick()` / `Files::pickMany()`
   (the system photo picker), which needs no permission.
3. Apps that do not use `MediaLibrary` need no change; their Android build loses the four permissions.

## 0.7.4 - 2026-11-17

- Android 7.0/7.1 support: the plugin declares minSdk 24 and every newer Android API it uses has a version check and fallback. Requires PAM Native 1.53.1 or later.

## 0.7.3 - 2026-11-01

- iOS: `Ready` informa `hasFlash` e `hasTorch` da lente ativa (`AVCaptureDevice`), de novo a cada troca de lente.
- Android: `Ready` informa `hasTorch` (= unidade de flash, `FLASH_INFO_AVAILABLE`).
- PHP: `CameraLens::$hasTorch` (false para hosts antigos).

## 0.7.2 - 2026-10-29

- Android: foco por toque opcional e comando PHP `focusAt()` com medição AF/AE/AWB.
- Android: preview COMPATIBLE quando o host ou ancestral exige recorte arredondado.
- Android: `Ready` informa `hasFlash` junto aos limites efetivos de zoom; PHP preserva hosts antigos.
- Contratos PHP e JVM para coordenadas, revisões e capacidades.


## 0.7.1 - 2026-10-28

- iOS tests: the media library and view capture tests import the PamNative
  core with `@testable`, since they exercise core helpers (`WireMap`,
  `PamPhotoAssetURI`, `FilesModule`) that stay internal; the plugin tests
  did not compile as their own Swift module. No change to the plugin code.

## 0.7.0

- Owns the optional media library and capture capability extracted from the 1.46 core.
- Preserves PHP aliases and native contracts during migration.


## 0.6.2 - 2026-10-28

- Android `CameraView`: a view created with `enabled=false` (hosts that gate
  the camera on its permission) never bound the camera when `enabled` turned
  true: black preview and no camera client in `dumpsys media.camera`. Enabling
  now binds; disabling (outside a recording) unbinds, so a hidden camera does
  not keep the device open.
- iOS `CameraView` follows the same rule: the capture session starts only
  when `enabled` is true (the permission prompt waits for it too) and
  `enabled=false` stops the session and removes its inputs and photo/movie
  outputs, so the camera indicator turns off. A recording in progress is
  finished and delivered first. Released and deallocated views also free
  their inputs and outputs. Contract: `tests/ios-camera-session`.

## 0.6.1 - 2026-10-26

- iOS: `CameraViewFactory` compiles again with Xcode 26. Inside the
  `Dictionary` helper, `max(1, v)` resolved to the instance method
  `Sequence.max` instead of the global function, so every app that linked the
  plugin failed to build for iOS. The clamps now call `Swift.max` explicitly.
  Verified in the 24-plugin iOS certification package (iPhone 17 Pro
  Simulator, iOS 26.5). No API, protocol or Android change.

## 0.6.0 - 2026-10-14

- Add opt-in native pinch zoom to `CameraView` (`pinchZoom()`, property
  `pinchZoom`): Android `ScaleGestureDetector` + CameraX `setZoomRatio`, iOS
  `UIPinchGestureRecognizer` + `videoZoomFactor`. Zoom = start ratio × scale
  since the gesture began, clamped to the lens minimum and
  `min(maxZoom, lens maximum)`.
- Add `maxZoom(float)` (property `maxZoom`, default 16) and
  `zoomResetRevision(int)` (property `zoomResetRevision`): each change after
  the first render resets zoom to 1× clamped to the effective range.
- `CameraEventKind::Ready` (1) now carries `facing`, `minZoom` and `maxZoom`
  (effective range), decoded as the new `CameraLens` 4th `onEvent` argument;
  it is re-sent after every lens/mode rebind.
- Add `CameraEventKind::DoubleTap = 7` with `doubleTapEvents()` and
  `doubleTapFlip()` (properties `doubleTapEvents`, `doubleTapFlip`): the flip
  switches back/front natively, except while recording.
- A pinch during the recording zoom ramp cancels the ramp and keeps the user's
  zoom; recording zoom without gestures behaves as in 0.5.2.
- Touches still pass through the view unless a gesture is enabled; detectors
  and recognizers exist only while enabled and are dropped on release.
- Append-only protocol: no event or enum value was renumbered and all new
  properties default to the previous behaviour. Pure zoom math has Android JVM
  tests and a Swift contract (`tests/ios-camera-zoom`, run in CI on macOS).
- Mac checklist (iOS was not compiled for this entry; verify on an iPhone
  before tagging):
  - Build a PAM host with the plugin in Xcode; `CameraViewFactory.swift`,
    `CameraZoomRange.swift` and `CameraRecordingZoom.swift` compile without
    warnings; run `tests/ios-camera-zoom` with `xcrun swiftc` (CI job).
  - `pinchZoom()`: pinch in/out on the back lens moves smoothly, stops at 1×
    (or the lens minimum) and at `min(maxZoom, device max)`; with
    `maxZoom(2)` it stops at 2×; pinching back from a clamp reacts at once.
  - `zoomResetRevision`: first render does not change zoom; each bump returns
    to 1×, also in the middle of a recording ramp.
  - `Ready`: logged once after start with the effective `minZoom`/`maxZoom`
    and again after `facing()` changes or a double-tap flip.
  - `doubleTapEvents()`: double tap reports `DoubleTap` without flipping;
    single taps on overlaid controls still work.
  - `doubleTapFlip()`: double tap switches lens and reports the new facing;
    while recording it only reports the event and the clip continues; a later
    `facing()` change from PHP still applies.
  - `recordingZoom(2.8, 1600)` without touching: ramp runs and resets on stop
    as in 0.5.2; pinching during the ramp stops it, keeps the pinched zoom
    and the stop does not snap back to 1×.
  - Disable the view and release it: no gesture recognizers remain
    (Instruments/Memory Graph), no zoom writes after release.

## 0.5.3 - 2026-10-07

- Android camera preview renders through a `SurfaceView`
  (`PreviewView.ImplementationMode.PERFORMANCE`, react-native-vision-camera's
  default): the camera buffers reach the compositor with their own colour
  space and range. The `TextureView` path re-sampled them through GL and
  showed a flatter, washed-out frame; on a Galaxy S10 the preview luminance
  over the same static scene moved from +9.1 to -6.6 levels against the React
  Native reference, with matching contrast. iOS already draws through
  `AVCaptureVideoPreviewLayer`.

## 0.5.2 - 2026-10-06

- Add optional `CameraView::recordingZoom(target, durationMillis)` and native
  `zoomTarget`/`zoomDurationMillis` properties. Zoom begins at recording start,
  clamps to the device range and resets on stop, disable, rebind or release.
- Keep recording timers and asynchronous camera setup owned by the live
  Android host; ignore callbacks after release.
- iOS treats successfully finalized duration-limited captures as usable files
  and updates the native duration limit for each recording.
- Add PHP zoom contract/validation tests and Android zoom range/progression
  tests. No additional dependencies.

## 0.5.1 - 2026-10-06

- Add `CameraMode::PhotoVideo` (3): one session with photo capture and video
  recording, for a shutter that takes a photo on tap and records while held
  (the React Native vision-camera photo + video outputs). Android binds
  Preview + ImageCapture + VideoCapture and falls back to the photo pipeline
  when the device rejects the combined streams; iOS adds the photo and movie
  outputs (plus the microphone when authorized).
- iOS: a record command on a session without the movie output (`Photo` mode)
  reports `Failure`, as on Android, instead of starting an unattached output.

## 0.5.0 - 2026-10-05

- iOS: `Media::transcode()` with AVAssetReader/AVAssetWriter (H.264 Main 4.1 /
  AAC-LC, Android preset targets and bitrate tiers, 2 s keyframes, fast start,
  `withoutAudio()`, cancellable progress through the same `transcodeNext`
  channel).
- iOS: `Media::image()` (`resize`/`crop`/`rotate`/`flip`/`format`, `probe()`
  with stored dimensions and EXIF orientation) on ImageIO/CoreGraphics with the
  Android geometry, and `Media::thumbnails()` batches; `ThumbnailFormat::Webp`
  where ImageIO can encode WebP; HTTPS video thumbnails.
- iOS: expose `PamMediaTranscoding` (Objective-C, contract version 1) for
  `pushinbr/pam-native-background-transfer` 0.4+.
- Fix: iOS `probe()`/`thumbnail()` resolve paths in the PAM file sandbox
  (`Application Support/pam-files`), matching Android and `FileReference`.
- iOS module work runs off the PHP thread (two workers).
- XCTest mirror of the Android geometry and module tests (`ios/Tests`).
  Uncompiled on the release machine; needs device validation.

## 0.4.0 - 2026-10-05

- Add `Media::transcode($src)->to()->preset(VideoPreset)->maxBitrate()->fastStart()->withoutAudio()->progress()->run()`:
  Media3 Transformer export to H.264 Main@4.1 / AAC-LC MP4 with bounded
  dimensions, 2 s keyframes, HDR→SDR tone mapping, mono→stereo, sample-rate
  normalization, cancellable `TranscodeTask` and native fast-start (`moov`
  before `mdat`) rewriting.
- Add `Media::image($src)` with `resize(w, h, ResizeMode)`, `onlyScaleDown()`,
  `crop()`, `rotate()`, `flip()`, `format(ImageFormat, quality)` and atomic
  `save()`, plus `probe()` returning display and stored dimensions with the
  EXIF `ExifOrientation`. Decoding subsamples to the needed resolution and caps
  decoded pixels.
- Add `Media::thumbnails([...Thumbnail])` batches with per-item results,
  scaled video frame extraction and HTTPS sources for remote videos;
  `ThumbnailFormat::Webp`.
- Expose `dev.pam.media.MediaTranscoding`, a stable JVM entry point (kept via
  consumer R8 rules) used by `pushinbr/pam-native-background-transfer` 0.3 to
  transcode inside its upload worker.
- Fix: Android `probe()`/`thumbnail()` now resolve paths in the PAM file
  sandbox (`filesDir/pam-files`), matching camera captures and `FileReference`.
- Android module work runs off the PHP thread on a bounded executor.
- Requires PAM Native `>=1.0.35 <2.0.0`. New APIs are Android-only for now;
  iOS keeps `probe()`, `thumbnail()` and the camera.
- Add Android JVM unit tests and instrumented tests.

## 0.3.2 - 2026-10-04

- Keep iOS image and video thumbnails inside both requested dimensions,
  including rotated EXIF images, and preserve the previous output if encoding fails.
- Resolve each sandbox path component before writing, so an intermediate
  symbolic link cannot redirect a thumbnail outside application storage.
- Guard non-finite AVFoundation metadata and run Swift thumbnail contracts on
  macOS alongside the PHP package checks.

## 0.2.5 - 2026-08-24

- Expand the plugin contract through the complete pre-1.0 PAM Native line.

## 0.2.4 - 2026-08-24

- Certify PAM Native 0.9.1 while preserving the supported 0.8 line.

## 0.2.3 - 2026-08-07

- Store embedded camera photos and videos in the PAM file sandbox and return
  renderer-safe relative paths, so captured media can be previewed, edited,
  uploaded and deleted through `FileReference` on Android and iOS.

## 0.2.2 - 2026-08-07

- Add a typed photo/video camera mode and bind only the active capture pipeline.
- Add CameraX quality fallback so embedded video capture works on constrained
  devices and Android emulators.
- Render Android previews through the compatible texture pipeline so modal
  overlays and declarative updates do not abandon the camera surface.
- Keep the Android preview touch-transparent so declarative camera controls
  layered by the host application receive their press events.

## 0.2.1 - 2026-08-05

- Fix CameraX callback return types so embedded camera hosts compile with the
  Kotlin toolchain shipped by PAM Native.

## 0.2.0 - 2026-08-05

- Add a typed embedded camera view with native preview, front/back lens,
  photo flash, photo capture and start/stop video recording commands.
- Add app-owned capture results, bounded recording duration, optional audio,
  Android CameraX integration and camera/microphone manifest metadata.

## 0.1.0 - 2026-08-01

- Initial public release of the documented PAM Native package contract.
- Add bounded input validation, sequential integer protocol enums, automated
  package tests, and PHP 8.4/8.5 continuous integration.
