package dev.pam.media

import android.Manifest
import android.graphics.Bitmap
import android.graphics.Color
import android.net.Uri
import android.os.Build
import android.os.ParcelFileDescriptor
import android.os.SystemClock
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import dev.pam.nativeapp.modules.ModuleResultStatus
import dev.pam.nativeapp.protocol.WireMap
import dev.pam.nativeapp.protocol.WireValue
import java.io.File
import java.util.concurrent.CountDownLatch
import java.util.concurrent.TimeUnit
import org.json.JSONArray
import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Before
import org.junit.Test
import org.junit.runner.RunWith

/**
 * MediaLibrary in an app that declares the README's gallery lines (this test
 * APK's manifest) and in apps that do not (declarations passed to the module):
 * the gallery lists what the app saved, and a missing line is a configuration
 * error, never an empty page (0.8.0).
 */
@RunWith(AndroidJUnit4::class)
class MediaLibraryInstrumentedTest {
    private val instrumentation = InstrumentationRegistry.getInstrumentation()
    private val context = instrumentation.targetContext
    private val root = File(context.filesDir, "pam-files")
    private val modules = mutableListOf<MediaLibraryModule>()
    private val saved = mutableListOf<Uri>()

    @Before
    fun setUp() {
        File(root, "media-library-test").deleteRecursively()
        val permissions = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            listOf(Manifest.permission.READ_MEDIA_IMAGES, Manifest.permission.READ_MEDIA_VIDEO)
        } else {
            listOf(Manifest.permission.READ_EXTERNAL_STORAGE)
        }
        permissions.forEach { shell("pm grant ${context.packageName} $it") }
    }

    @After
    fun tearDown() {
        saved.forEach { uri -> runCatching { context.contentResolver.delete(uri, null, null) } }
        modules.forEach(MediaLibraryModule::close)
        File(root, "media-library-test").deleteRecursively()
    }

    @Test
    fun anAppWithTheReadmeLinesListsTheImageItSaved() {
        // Android 9 and older save through WRITE_EXTERNAL_STORAGE and an activity; the CI emulator is API 34.
        assumeTrue(Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q)
        val module = module(null)
        writePng("media-library-test/gallery.png")
        val (saveStatus, saveValues) = call(
            module,
            "save",
            mapOf(
                "path" to WireValue.Text("media-library-test/gallery.png"),
                "album" to WireValue.Text(ALBUM),
                "mimeType" to WireValue.Text("image/png"),
                "name" to WireValue.Text("pam-media-library-test.png"),
            ),
        )
        assertEquals(saveValues.toString(), ModuleResultStatus.SUCCESS, saveStatus)
        val item = JSONObject(saveValues.text("item"))
        saved += Uri.parse(item.getString("uri"))
        val id = item.getString("id")

        // MediaProvider fills the size (the gallery lists only size > 0) when it scans the published file.
        val listed = eventually("the saved image is not in the first page") {
            val (status, values) = call(
                module,
                "assets",
                mapOf("type" to WireValue.Integer(MediaLibraryModule.TYPE_IMAGE), "limit" to WireValue.Integer(200)),
            )
            assertEquals(values.toString(), ModuleResultStatus.SUCCESS, status)
            JSONArray(values.text("items")).objects().firstOrNull { it.getString("id") == id }
        }
        assertEquals("image/png", listed.getString("mimeType"))
        assertEquals(ALBUM, listed.getString("albumTitle"))

        val (albumStatus, albumValues) = call(
            module,
            "albums",
            mapOf("type" to WireValue.Integer(MediaLibraryModule.TYPE_IMAGE)),
        )
        assertEquals(albumValues.toString(), ModuleResultStatus.SUCCESS, albumStatus)
        assertTrue(JSONArray(albumValues.text("items")).objects().any { it.getString("title") == ALBUM && it.getInt("count") >= 1 })

        val (thumbnailStatus, thumbnailValues) = call(
            module,
            "thumbnail",
            mapOf("id" to WireValue.Text(id), "maxPx" to WireValue.Integer(96)),
        )
        assertEquals(thumbnailValues.toString(), ModuleResultStatus.SUCCESS, thumbnailStatus)
        assertTrue(File(Uri.parse(thumbnailValues.text("uri")).path!!).length() > 0)
    }

    @Test
    fun anAppWithoutTheLinesGetsTheConfigurationErrorEvenWithTheGrants() {
        val module = module(emptySet())
        val expected = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            "MediaLibrary needs android.permission.READ_MEDIA_IMAGES and android.permission.READ_MEDIA_VIDEO: " +
                "add them to \"android.permissions\" in pam-native.json, " +
                "with android.permission.READ_EXTERNAL_STORAGE for Android 12 and older"
        } else {
            "MediaLibrary needs android.permission.READ_EXTERNAL_STORAGE: add it to \"android.permissions\" in pam-native.json"
        }
        for ((method, values) in listOf(
            "assets" to mapOf("type" to WireValue.Integer(MediaLibraryModule.TYPE_MEDIA)),
            "albums" to mapOf("type" to WireValue.Integer(MediaLibraryModule.TYPE_MEDIA)),
            "thumbnail" to mapOf("id" to WireValue.Text("1"), "maxPx" to WireValue.Integer(96)),
        )) {
            val (status, result) = call(module, method, values)
            assertEquals(method, ModuleResultStatus.FAILURE, status)
            assertEquals(method, expected, result.text("message"))
        }
    }

    @Test
    fun aKindTheAppDoesNotDeclareFailsInsteadOfListingNothing() {
        assumeTrue(Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU)
        val module = module(setOf(Manifest.permission.READ_MEDIA_IMAGES))
        val (videoStatus, videoResult) = call(
            module,
            "assets",
            mapOf("type" to WireValue.Integer(MediaLibraryModule.TYPE_VIDEO)),
        )
        assertEquals(ModuleResultStatus.FAILURE, videoStatus)
        assertEquals(
            "MediaLibrary needs android.permission.READ_MEDIA_VIDEO: add it to \"android.permissions\" in pam-native.json, " +
                "with android.permission.READ_EXTERNAL_STORAGE for Android 12 and older",
            videoResult.text("message"),
        )
        val (imageStatus, imageResult) = call(
            module,
            "assets",
            mapOf("type" to WireValue.Integer(MediaLibraryModule.TYPE_IMAGE)),
        )
        assertEquals(imageResult.toString(), ModuleResultStatus.SUCCESS, imageStatus)
    }

    private fun module(declared: Set<String>?): MediaLibraryModule =
        MediaLibraryModule(context, declared).also(modules::add)

    private fun call(
        module: MediaLibraryModule,
        method: String,
        values: Map<String, WireValue>,
    ): Pair<ModuleResultStatus, Map<String, WireValue>> {
        val latch = CountDownLatch(1)
        var status = ModuleResultStatus.FAILURE
        var payload = ByteArray(0)
        module.invoke(method, WireMap.encode(values)) { s, p ->
            status = s
            payload = p
            latch.countDown()
        }
        assertTrue("$method timed out", latch.await(30, TimeUnit.SECONDS))
        return status to if (status == ModuleResultStatus.SUCCESS) {
            WireMap.decode(payload)
        } else {
            mapOf("message" to WireValue.Text(String(payload)))
        }
    }

    /** Polls [probe] until it returns a value, for state MediaProvider updates on its own thread. */
    private fun <T : Any> eventually(message: String, probe: () -> T?): T {
        val deadline = SystemClock.uptimeMillis() + 10_000
        while (true) {
            probe()?.let { return it }
            assertTrue(message, SystemClock.uptimeMillis() < deadline)
            SystemClock.sleep(100)
        }
    }

    private fun writePng(path: String) {
        val bitmap = Bitmap.createBitmap(64, 48, Bitmap.Config.ARGB_8888).apply { eraseColor(Color.MAGENTA) }
        val file = File(root, path).apply { parentFile?.mkdirs() }
        file.outputStream().use { bitmap.compress(Bitmap.CompressFormat.PNG, 100, it) }
        bitmap.recycle()
    }

    /** Runs a shell command and waits for it to finish (its output ends when it exits). */
    private fun shell(command: String) {
        ParcelFileDescriptor.AutoCloseInputStream(instrumentation.uiAutomation.executeShellCommand(command))
            .use { it.readBytes() }
    }

    private fun Map<String, WireValue>.text(key: String): String = (this[key] as WireValue.Text).value

    private fun JSONArray.objects(): List<JSONObject> = List(length()) { getJSONObject(it) }

    private companion object {
        const val ALBUM = "PAM media test"
    }
}
