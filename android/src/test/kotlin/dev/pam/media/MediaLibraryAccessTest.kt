package dev.pam.media

import org.junit.Assert.assertEquals
import org.junit.Test

class MediaLibraryAccessTest {
    private val images = "android.permission.READ_MEDIA_IMAGES"
    private val videos = "android.permission.READ_MEDIA_VIDEO"
    private val selected = "android.permission.READ_MEDIA_VISUAL_USER_SELECTED"
    private val legacy = "android.permission.READ_EXTERNAL_STORAGE"
    private val readmeLines = setOf(images, videos, selected, legacy)

    @Test
    fun eachTypeNeedsOnlyItsOwnMediaPermissionFromAndroid13() {
        for (sdk in listOf(33, 34, 36)) {
            assertEquals(listOf(images), MediaLibraryAccess.required(MediaLibraryModule.TYPE_IMAGE, sdk))
            assertEquals(listOf(videos), MediaLibraryAccess.required(MediaLibraryModule.TYPE_VIDEO, sdk))
            assertEquals(listOf(images, videos), MediaLibraryAccess.required(MediaLibraryModule.TYPE_MEDIA, sdk))
        }
    }

    @Test
    fun android12AndOlderNeedReadExternalStorageForEveryType() {
        for (sdk in listOf(24, 29, 32)) {
            for (type in listOf(MediaLibraryModule.TYPE_IMAGE, MediaLibraryModule.TYPE_VIDEO, MediaLibraryModule.TYPE_MEDIA)) {
                assertEquals(listOf(legacy), MediaLibraryAccess.required(type, sdk))
            }
        }
    }

    @Test
    fun theReadmeLinesSatisfyEveryCallOnEveryRelease() {
        for (sdk in listOf(24, 32, 33, 34, 36)) {
            for (type in listOf(1L, 2L, 3L, 4L, 5L)) {
                assertEquals(emptyList<String>(), MediaLibraryAccess.missing(type, sdk, readmeLines::contains))
            }
            assertEquals(emptyList<String>(), MediaLibraryAccess.missingForThumbnail(sdk, readmeLines::contains))
        }
    }

    @Test
    fun anAppThatDeclaresNothingGetsTheLinesItMustAdd() {
        val none = { _: String -> false }
        assertEquals(listOf(images, videos), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_MEDIA, 34, none))
        assertEquals(listOf(legacy), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_MEDIA, 30, none))
        assertEquals(listOf(images, videos), MediaLibraryAccess.missingForThumbnail(36, none))
        assertEquals(listOf(legacy), MediaLibraryAccess.missingForThumbnail(26, none))
    }

    @Test
    fun aKindTheAppDoesNotDeclareIsAnErrorInsteadOfAnEmptyPage() {
        val imagesOnly = setOf(images, selected, legacy)
        assertEquals(emptyList<String>(), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_IMAGE, 34, imagesOnly::contains))
        assertEquals(listOf(videos), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_VIDEO, 34, imagesOnly::contains))
        assertEquals(listOf(videos), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_MEDIA, 34, imagesOnly::contains))
        // The same app lists both kinds on Android 12, where one permission covers the gallery.
        assertEquals(emptyList<String>(), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_MEDIA, 32, imagesOnly::contains))
    }

    @Test
    fun aThumbnailNeedsOneDeclaredKind() {
        val videosOnly = setOf(videos)
        assertEquals(emptyList<String>(), MediaLibraryAccess.missingForThumbnail(34, videosOnly::contains))
        assertEquals(listOf(legacy), MediaLibraryAccess.missingForThumbnail(32, videosOnly::contains))
    }

    @Test
    fun readMediaVisualUserSelectedIsNeverRequired() {
        val withoutSelected = setOf(images, videos, legacy)
        for (sdk in listOf(33, 34, 36)) {
            assertEquals(emptyList<String>(), MediaLibraryAccess.missing(MediaLibraryModule.TYPE_MEDIA, sdk, withoutSelected::contains))
        }
    }

    @Test
    fun theErrorNamesTheMissingLinesAndTheOneForOlderReleases() {
        assertEquals(
            "MediaLibrary needs android.permission.READ_MEDIA_IMAGES and android.permission.READ_MEDIA_VIDEO: " +
                "add them to \"android.permissions\" in pam-native.json, " +
                "with android.permission.READ_EXTERNAL_STORAGE for Android 12 and older",
            MediaLibraryAccess.notDeclared(listOf(images, videos), 34),
        )
        assertEquals(
            "MediaLibrary needs android.permission.READ_MEDIA_VIDEO: add it to \"android.permissions\" in pam-native.json, " +
                "with android.permission.READ_EXTERNAL_STORAGE for Android 12 and older",
            MediaLibraryAccess.notDeclared(listOf(videos), 33),
        )
        assertEquals(
            "MediaLibrary needs android.permission.READ_EXTERNAL_STORAGE: add it to \"android.permissions\" in pam-native.json",
            MediaLibraryAccess.notDeclared(listOf(legacy), 32),
        )
    }
}
