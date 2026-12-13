package com.christopheraldoo.petheal.ui.components

import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.assertHeightIsAtLeast
import androidx.activity.ComponentActivity
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onAllNodesWithTag
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.performClick
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.dp
import com.christopheraldoo.petheal.ui.theme.PetHealTheme
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test

/**
 * UI test navigasi bawah (audit A11Y-01/UX-01).
 *
 * Pada font scale 130% lima label tidak muat di layar 360dp dan sebelumnya
 * terpotong menjadi "…". Aturan yang diuji di sini:
 *  - 100%: label tampil.
 *  - 130%: label disembunyikan, tetapi nama tab tetap tersedia lewat
 *    contentDescription ikon (TalkBack).
 *  - target sentuh setiap tab minimal 48dp.
 */
class BottomNavAccessibilityTest {

    @get:Rule
    val compose = createAndroidComposeRule<ComponentActivity>()

    private fun setNav(fontScale: Float, onSelect: (PetHealTab) -> Unit = {}) {
        compose.setContent {
            PetHealTheme {
                val base = LocalDensity.current
                CompositionLocalProvider(
                    LocalDensity provides Density(base.density, fontScale)
                ) {
                    PetHealFloatingBottomNav(
                        selected = PetHealTab.Home,
                        onSelect = onSelect
                    )
                }
            }
        }
    }

        @Test
    fun showsFiveLabelsAtNormalFontScale() {
        setNav(1.0f)

        assertEquals(
            5,
            compose.onAllNodesWithTag(PetHealNavTestTags.Label, useUnmergedTree = true)
                .fetchSemanticsNodes().size
        )
    }

        @Test
    fun hidesLabelsAt130PercentButKeepsTalkBackLabels() {
        setNav(1.3f)

        compose.onAllNodesWithTag(PetHealNavTestTags.Label, useUnmergedTree = true)
            .fetchSemanticsNodes()
            .let { assertEquals(0, it.size) }

        // Nama tab tetap diumumkan: ikon membawa contentDescription.
        PetHealTab.entries.forEach { tab ->
            compose.onNodeWithContentDescription(tab.label, useUnmergedTree = true)
                .assertExists()
        }
    }

        @Test
    fun everyTabIsClickableAndAtLeast48dp() {
        var selected: PetHealTab? = null
        setNav(1.0f) { selected = it }

        PetHealTab.entries.forEach { tab ->
            compose.onNodeWithTag(PetHealNavTestTags.tab(tab))
                .assertHeightIsAtLeast(48.dp)
                .assertIsDisplayed()
        }

        compose.onNodeWithTag(PetHealNavTestTags.tab(PetHealTab.Records)).performClick()
        compose.waitForIdle()

        assertEquals(PetHealTab.Records, selected)
    }
}
