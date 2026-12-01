package com.christopheraldoo.petheal.ui.screens.auth

import androidx.compose.animation.AnimatedContent
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.scaleIn
import androidx.compose.animation.scaleOut
import androidx.compose.animation.slideInHorizontally
import androidx.compose.animation.slideOutHorizontally
import androidx.compose.animation.togetherWith
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsPressedAsState
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.ArrowForward
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.ui.theme.Brand

/**
 * Onboarding — tampil sekali saat aplikasi pertama kali dibuka.
 *
 * Alur 5 langkah: kenalan → cari klinik → pesan jadwal → rekam medis → tetap terhubung.
 *
 * Aturan visual:
 * - Satu warna aksi (`Brand.primary`); gradien hanya glow tipis di belakang
 *   ilustrasi, bukan latar tombol/header.
 * - Ilustrasi digambar oleh Compose ([OnboardingArtwork]), bukan foto jaringan,
 *   sehingga tidak pernah muncul kotak kosong saat offline.
 * - Tombol utama minimal 56dp, tombol samping 56dp, area "Lewati" 48dp.
 */
@Composable
fun OnboardingScreen(
    onNavigateToLogin: () -> Unit,
    viewModel: OnboardingViewModel = hiltViewModel()
) {
    val pages = onboardingPages()
    var currentPage by rememberSaveable { mutableIntStateOf(0) }
    val isLast = currentPage == pages.lastIndex

    fun finish() {
        viewModel.markOnboardingSeen()
        onNavigateToLogin()
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Brand.page)
            .statusBarsPadding()
            .navigationBarsPadding()
    ) {
        OnboardingHeader(onSkip = { finish() })

        AnimatedContent(
            targetState = currentPage,
            transitionSpec = {
                val forward = targetState > initialState
                val enter = slideInHorizontally(tween(420, easing = FastOutSlowInEasing)) {
                    if (forward) it / 5 else -it / 5
                } + fadeIn(tween(260))
                val exit = slideOutHorizontally(tween(420, easing = FastOutSlowInEasing)) {
                    if (forward) -it / 8 else it / 8
                } + fadeOut(tween(180))
                enter togetherWith exit
            },
            label = "onboarding_page",
            modifier = Modifier
                .weight(1f)
                .fillMaxWidth()
        ) { page ->
            OnboardingPageContent(page = pages[page], pageIndex = page)
        }

        OnboardingFooter(
            total = pages.size,
            current = currentPage,
            isLast = isLast,
            onBack = { if (currentPage > 0) currentPage-- },
            onNext = {
                if (isLast) finish() else currentPage++
            }
        )
    }
}

// ── Header: identitas aplikasi + lewati ─────────────────────────────────────

@Composable
private fun OnboardingHeader(onSkip: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 20.dp)
            .padding(top = 14.dp, bottom = 6.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Box(
            modifier = Modifier
                .size(34.dp)
                .clip(RoundedCornerShape(11.dp))
                .background(Brand.primary),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = Icons.Filled.Pets,
                contentDescription = null,
                tint = Color.White,
                modifier = Modifier.size(18.dp)
            )
        }
        Spacer(Modifier.width(9.dp))
        Column(Modifier.weight(1f)) {
            Text(
                text = stringResource(R.string.app_name),
                fontSize = 14.sp,
                fontWeight = FontWeight.ExtraBold,
                color = Brand.textPrimary,
                letterSpacing = 0.2.sp
            )
            Text(
                text = stringResource(R.string.onboarding_brand_tagline),
                fontSize = 10.sp,
                fontWeight = FontWeight.Medium,
                color = Brand.textTertiary
            )
        }
        // "Lewati" sebagai pill bertepi: jelas terbaca dan tetap 48dp.
        TextButton(
            onClick = onSkip,
            shape = RoundedCornerShape(50),
            colors = ButtonDefaults.textButtonColors(contentColor = Brand.textSecondary),
            contentPadding = PaddingValues(horizontal = 14.dp),
            modifier = Modifier
                .heightIn(min = 48.dp)
                .border(1.dp, Brand.border, RoundedCornerShape(50))
        ) {
            Text(
                text = stringResource(R.string.onboarding_skip),
                fontSize = 13.5.sp,
                fontWeight = FontWeight.Bold
            )
        }
    }
}

// ── Isi per halaman ─────────────────────────────────────────────────────────

private data class OnboardingPage(
    val art: OnboardingArt,
    val eyebrow: String,
    val titleLead: String,
    val titleHighlight: String,
    val titleTail: String,
    val subtitle: String,
    val chips: List<String>
)

@Composable
private fun onboardingPages(): List<OnboardingPage> = listOf(
    OnboardingPage(
        art = OnboardingArt.Welcome,
        eyebrow = stringResource(R.string.onboarding_welcome_eyebrow),
        titleLead = stringResource(R.string.onboarding_welcome_title),
        titleHighlight = stringResource(R.string.onboarding_welcome_highlight),
        titleTail = stringResource(R.string.onboarding_welcome_tail),
        subtitle = stringResource(R.string.onboarding_welcome_desc),
        chips = listOf(
            stringResource(R.string.onboarding_welcome_chip_1),
            stringResource(R.string.onboarding_welcome_chip_2),
            stringResource(R.string.onboarding_welcome_chip_3)
        )
    ),
    OnboardingPage(
        art = OnboardingArt.Discover,
        eyebrow = stringResource(R.string.onboarding_discover_eyebrow),
        titleLead = stringResource(R.string.onboarding_discover_title),
        titleHighlight = stringResource(R.string.onboarding_discover_highlight),
        titleTail = stringResource(R.string.onboarding_discover_tail),
        subtitle = stringResource(R.string.onboarding_discover_desc),
        chips = listOf(
            stringResource(R.string.onboarding_discover_chip_1),
            stringResource(R.string.onboarding_discover_chip_2),
            stringResource(R.string.onboarding_discover_chip_3)
        )
    ),
    OnboardingPage(
        art = OnboardingArt.Booking,
        eyebrow = stringResource(R.string.onboarding_booking_eyebrow),
        titleLead = stringResource(R.string.onboarding_booking_title),
        titleHighlight = stringResource(R.string.onboarding_booking_highlight),
        titleTail = stringResource(R.string.onboarding_booking_tail),
        subtitle = stringResource(R.string.onboarding_booking_desc),
        chips = listOf(
            stringResource(R.string.onboarding_booking_chip_1),
            stringResource(R.string.onboarding_booking_chip_2),
            stringResource(R.string.onboarding_booking_chip_3)
        )
    ),
    OnboardingPage(
        art = OnboardingArt.Records,
        eyebrow = stringResource(R.string.onboarding_records_eyebrow),
        titleLead = stringResource(R.string.onboarding_records_title),
        titleHighlight = stringResource(R.string.onboarding_records_highlight),
        titleTail = stringResource(R.string.onboarding_records_tail),
        subtitle = stringResource(R.string.onboarding_records_desc),
        chips = listOf(
            stringResource(R.string.onboarding_records_chip_1),
            stringResource(R.string.onboarding_records_chip_2),
            stringResource(R.string.onboarding_records_chip_3)
        )
    ),
    OnboardingPage(
        art = OnboardingArt.Connect,
        eyebrow = stringResource(R.string.onboarding_connect_eyebrow),
        titleLead = stringResource(R.string.onboarding_connect_title),
        titleHighlight = stringResource(R.string.onboarding_connect_highlight),
        titleTail = stringResource(R.string.onboarding_connect_tail),
        subtitle = stringResource(R.string.onboarding_connect_desc),
        chips = listOf(
            stringResource(R.string.onboarding_connect_chip_1),
            stringResource(R.string.onboarding_connect_chip_2),
            stringResource(R.string.onboarding_connect_chip_3)
        )
    )
)

@Composable
private fun OnboardingPageContent(page: OnboardingPage, pageIndex: Int) {
    // Satu nilai progres per halaman -> semua elemen muncul berurutan (staggered),
    // tanpa animasi terpisah yang saling bertabrakan.
    val enter = remember(pageIndex) { Animatable(0f) }
    LaunchedEffect(pageIndex) {
        enter.animateTo(1f, tween(durationMillis = 760, easing = FastOutSlowInEasing))
    }

    // Elemen ke-i mulai bergerak di i*0.11 dan selesai 0.55 kemudian.
    fun staged(i: Int): Float =
        ((enter.value - i * 0.11f) / 0.55f).coerceIn(0f, 1f)

    Box(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState()),
        contentAlignment = Alignment.Center
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 24.dp)
                .padding(top = 8.dp, bottom = 16.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            // Ilustrasi: naik + membesar sedikit.
            Box(
                modifier = Modifier.graphicsLayer {
                    val p = staged(0)
                    alpha = p
                    translationY = (1f - p) * 26.dp.toPx()
                    val s = 0.94f + 0.06f * p
                    scaleX = s
                    scaleY = s
                }
            ) {
                OnboardingStage(art = page.art)
            }

            Spacer(Modifier.height(6.dp))

            // Label langkah
            Row(
                modifier = Modifier.graphicsLayer {
                    val p = staged(1)
                    alpha = p
                    translationY = (1f - p) * 16.dp.toPx()
                },
                verticalAlignment = Alignment.CenterVertically
            ) {
                Box(
                    Modifier
                        .height(2.dp)
                        .width(18.dp)
                        .clip(CircleShape)
                        .background(Brand.primary)
                )
                Spacer(Modifier.width(8.dp))
                Text(
                    text = page.eyebrow.uppercase(),
                    fontSize = 11.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.primaryDeep,
                    letterSpacing = 1.4.sp
                )
            }

            Spacer(Modifier.height(10.dp))

            Text(
                text = buildAnnotatedString {
                    append(page.titleLead)
                    if (page.titleLead.isNotEmpty()) append(' ')
                    withStyle(SpanStyle(color = Brand.primary)) { append(page.titleHighlight) }
                    if (page.titleTail.isNotEmpty()) {
                        // Tanda baca menempel, kata biasa diberi spasi.
                        if (page.titleTail.first() in ".!?,:;") append(page.titleTail)
                        else {
                            append(' ')
                            append(page.titleTail)
                        }
                    }
                },
                fontSize = 28.sp,
                lineHeight = 34.sp,
                fontWeight = FontWeight.ExtraBold,
                color = Brand.textPrimary,
                textAlign = TextAlign.Center,
                letterSpacing = (-0.4).sp,
                modifier = Modifier
                    .widthIn(max = 330.dp)
                    .graphicsLayer {
                        val p = staged(2)
                        alpha = p
                        translationY = (1f - p) * 18.dp.toPx()
                    }
            )

            Spacer(Modifier.height(12.dp))

            Text(
                text = page.subtitle,
                fontSize = 14.5.sp,
                lineHeight = 21.sp,
                fontWeight = FontWeight.Medium,
                color = Brand.textSecondary,
                textAlign = TextAlign.Center,
                modifier = Modifier
                    .widthIn(max = 330.dp)
                    .graphicsLayer {
                        val p = staged(3)
                        alpha = p
                        translationY = (1f - p) * 18.dp.toPx()
                    }
            )

            Spacer(Modifier.height(18.dp))

            Row(
                horizontalArrangement = Arrangement.spacedBy(6.dp),
                verticalAlignment = Alignment.CenterVertically,
                modifier = Modifier.graphicsLayer {
                    val p = staged(4)
                    alpha = p
                    translationY = (1f - p) * 14.dp.toPx()
                }
            ) {
                page.chips.forEach { chip ->
                    Box(
                        modifier = Modifier
                            .clip(RoundedCornerShape(50))
                            .background(Brand.card)
                            .border(1.dp, Brand.border, RoundedCornerShape(50))
                            .padding(horizontal = 10.dp, vertical = 6.dp)
                    ) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Box(
                                Modifier
                                    .size(4.dp)
                                    .clip(CircleShape)
                                    .background(Brand.primary)
                            )
                            Spacer(Modifier.width(5.dp))
                            Text(
                                text = chip,
                                fontSize = 10.5.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = Brand.textPrimary
                            )
                        }
                    }
                }
            }
        }
    }
}

// ── Footer: progres langkah + navigasi ──────────────────────────────────────

@Composable
private fun OnboardingFooter(
    total: Int,
    current: Int,
    isLast: Boolean,
    onBack: () -> Unit,
    onNext: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 24.dp)
            .padding(top = 10.dp, bottom = 24.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = stringResource(R.string.onboarding_step_of, current + 1, total),
                fontSize = 11.5.sp,
                fontWeight = FontWeight.Bold,
                color = Brand.textTertiary,
                letterSpacing = 0.3.sp
            )
            Spacer(Modifier.weight(1f))
            StepProgress(total = total, current = current, modifier = Modifier.width(120.dp))
        }

        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            AnimatedVisibility(
                visible = current > 0,
                enter = fadeIn(tween(180)) + scaleIn(tween(220), initialScale = 0.85f),
                exit = fadeOut(tween(120)) + scaleOut(tween(120), targetScale = 0.85f)
            ) {
                OutlinedButton(
                    onClick = onBack,
                    shape = RoundedCornerShape(16.dp),
                    border = BorderStroke(1.dp, Brand.border),
                    colors = ButtonDefaults.outlinedButtonColors(
                        containerColor = Brand.card,
                        contentColor = Brand.textPrimary
                    ),
                    contentPadding = PaddingValues(0.dp),
                    modifier = Modifier.size(56.dp)
                ) {
                    Icon(
                        imageVector = Icons.Filled.ArrowBack,
                        contentDescription = stringResource(R.string.onboarding_back),
                        modifier = Modifier.size(20.dp)
                    )
                }
            }

            val interaction = remember { MutableInteractionSource() }
            val pressed by interaction.collectIsPressedAsState()
            val pressScale by animateFloatAsState(
                targetValue = if (pressed) 0.975f else 1f,
                animationSpec = spring(stiffness = Spring.StiffnessMediumLow),
                label = "press_scale"
            )

            Button(
                onClick = onNext,
                interactionSource = interaction,
                shape = RoundedCornerShape(16.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = Brand.primary,
                    contentColor = Color.White
                ),
                elevation = ButtonDefaults.buttonElevation(defaultElevation = 0.dp),
                contentPadding = PaddingValues(horizontal = 20.dp),
                modifier = Modifier
                    .weight(1f)
                    .height(56.dp)
                    .graphicsLayer {
                        scaleX = pressScale
                        scaleY = pressScale
                    }
            ) {
                AnimatedContent(
                    targetState = isLast,
                    transitionSpec = {
                        (fadeIn(tween(180)) + slideInHorizontally(tween(220)) { it / 3 }) togetherWith
                            (fadeOut(tween(140)) + slideOutHorizontally(tween(140)) { -it / 3 })
                    },
                    label = "cta_label"
                ) { last ->
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            text = stringResource(
                                if (last) R.string.onboarding_start else R.string.onboarding_next
                            ),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            letterSpacing = 0.1.sp
                        )
                        Spacer(Modifier.width(8.dp))
                        Icon(
                            imageVector = Icons.Filled.ArrowForward,
                            contentDescription = null,
                            modifier = Modifier.size(19.dp)
                        )
                    }
                }
            }
        }
    }
}

/** Progres tersegmentasi: satu blok per langkah, yang sudah dilewati terisi penuh. */
@Composable
private fun StepProgress(total: Int, current: Int, modifier: Modifier = Modifier) {
    Row(
        modifier = modifier,
        horizontalArrangement = Arrangement.spacedBy(5.dp)
    ) {
        repeat(total) { index ->
            val fraction by animateFloatAsState(
                targetValue = if (index <= current) 1f else 0f,
                animationSpec = tween(durationMillis = 380, easing = FastOutSlowInEasing),
                label = "step_$index"
            )
            Box(
                modifier = Modifier
                    .weight(1f)
                    .height(4.dp)
                    .clip(CircleShape)
                    .background(Brand.border)
            ) {
                Box(
                    Modifier
                        .fillMaxHeight()
                        .fillMaxWidth(fraction)
                        .clip(CircleShape)
                        .background(Brand.primary)
                )
            }
        }
    }
}
