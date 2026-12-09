package dev.pam.media

import android.Manifest
import android.annotation.SuppressLint
import android.os.Build

/**
 * The gallery permissions [MediaLibraryModule] needs in the application's
 * manifest (0.8.0). The plugin declares none of them: Google Play lets an app
 * targeting Android 13+ declare READ_MEDIA_IMAGES or READ_MEDIA_VIDEO only
 * when broad gallery access is its core function, so each app that lists the
 * gallery opts in through `android.permissions` in pam-native.json. A call
 * without them is a configuration error that names the missing lines, never a
 * page that comes back empty.
 *
 * Only the lines this Android release reads can be checked: a
 * READ_EXTERNAL_STORAGE capped at maxSdkVersion 32 is not in the package's
 * requested permissions on Android 13+, so the message there also names it
 * for older devices.
 */
internal object MediaLibraryAccess {
    /**
     * The declarations that listing [type] (a `MediaPickerType` value) needs on [sdk].
     * The READ_MEDIA_* names are constants compared with the manifest, never an API
     * call, and they are returned only for Android 13+.
     */
    @SuppressLint("InlinedApi")
    fun required(type: Long, sdk: Int): List<String> = when {
        sdk < Build.VERSION_CODES.TIRAMISU -> listOf(Manifest.permission.READ_EXTERNAL_STORAGE)
        type == MediaLibraryModule.TYPE_IMAGE -> listOf(Manifest.permission.READ_MEDIA_IMAGES)
        type == MediaLibraryModule.TYPE_VIDEO -> listOf(Manifest.permission.READ_MEDIA_VIDEO)
        else -> listOf(Manifest.permission.READ_MEDIA_IMAGES, Manifest.permission.READ_MEDIA_VIDEO)
    }

    /** What [required] lacks in the manifest; empty when [type] can be listed. */
    fun missing(type: Long, sdk: Int, declared: (String) -> Boolean): List<String> =
        required(type, sdk).filterNot(declared)

    /**
     * A thumbnail is for an asset of either kind, and an app reads only the
     * kinds it declares, so one kind is enough. With neither, it names both.
     */
    fun missingForThumbnail(sdk: Int, declared: (String) -> Boolean): List<String> =
        if (missing(MediaLibraryModule.TYPE_IMAGE, sdk, declared).isEmpty() ||
            missing(MediaLibraryModule.TYPE_VIDEO, sdk, declared).isEmpty()
        ) {
            emptyList()
        } else {
            missing(MediaLibraryModule.TYPE_MEDIA, sdk, declared)
        }

    /** The configuration error for [missing] (not empty), as PHP receives it. */
    fun notDeclared(missing: List<String>, sdk: Int): String {
        val lines = missing.joinToString(" and ")
        val pronoun = if (missing.size == 1) "it" else "them"
        val older = if (sdk >= Build.VERSION_CODES.TIRAMISU) {
            ", with ${Manifest.permission.READ_EXTERNAL_STORAGE} for Android 12 and older"
        } else {
            ""
        }
        return "MediaLibrary needs $lines: add $pronoun to \"android.permissions\" in pam-native.json$older"
    }
}
