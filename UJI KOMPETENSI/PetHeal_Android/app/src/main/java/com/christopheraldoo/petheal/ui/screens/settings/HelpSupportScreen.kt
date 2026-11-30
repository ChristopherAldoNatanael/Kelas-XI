package com.christopheraldoo.petheal.ui.screens.settings

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.BugReport
import androidx.compose.material.icons.filled.Call
import androidx.compose.material.icons.filled.Chat
import androidx.compose.material.icons.filled.Email
import androidx.compose.material.icons.filled.Emergency
import androidx.compose.material.icons.filled.ExpandMore
import androidx.compose.material.icons.filled.HelpOutline
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.WarningDeep
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.util.normalizeWhatsAppNumber
import com.christopheraldoo.petheal.util.openClinicEmail
import com.christopheraldoo.petheal.util.openClinicPhone
import com.christopheraldoo.petheal.util.openWhatsApp

/**
 * Halaman Bantuan & Dukungan.
 *
 * Satu kartu kontak, satu peringatan darurat, lalu FAQ dan pelaporan masalah.
 * Kontak TIDAK boleh muncul di tiga tempat sekaligus: sebelumnya nomor yang
 * sama tampil di banner WhatsApp, kartu telepon, kartu klinik, dan panel
 * darurat sehingga halaman terasa berulang. Sekarang seluruh kanal berada di
 * [PrimaryContactCard] dan panel darurat hanya berisi panduan (tanpa tombol
 * kontak duplikat).
 *
 * Sumber kontak: klinik TERDEKAT dari lokasi pengguna, bukan klinik transaksi.
 * Bila lokasi belum ada, daftar dimuat tanpa koordinat dan UI menjelaskan
 * bahwa jarak belum tersedia — nomor telepon tetap dapat dipakai.
 */
@Composable
fun HelpSupportScreen(
    onNavigateBack: () -> Unit,
    onOpenDiscovery: () -> Unit = {},
    viewModel: HelpSupportViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()
    val context = LocalContext.current

    LaunchedEffect(Unit) {
        viewModel.loadNearestClinic()
        viewModel.loadSupportContact()
    }

    val contact = state.nearestClinic ?: state.contact
    val clinicName = contact?.clinicName?.trim()?.takeIf { it.isNotBlank() }
    val hasPhone = normalizeWhatsAppNumber(contact?.phone) != null
    val hasEmail = !contact?.email.isNullOrBlank()

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .verticalScroll(rememberScrollState())
    ) {
        Header(onNavigateBack = onNavigateBack)

        Column(
            modifier = Modifier.padding(horizontal = 20.dp, vertical = 18.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            PrimaryContactCard(
                state = state,
                clinicName = clinicName,
                hasPhone = hasPhone,
                hasEmail = hasEmail,
                onCall = { openClinicPhone(context, contact?.phone) },
                onChat = {
                    if (hasPhone) {
                        openWhatsApp(context, contact?.phone, state.helpMessage)
                    } else {
                        openClinicEmail(context, contact?.email, "Bantuan PetHeal")
                    }
                },
                onEmail = {
                    openClinicEmail(context, contact?.email, "Bantuan PetHeal")
                },
                onOpenDiscovery = onOpenDiscovery,
                onRetry = {
                    viewModel.loadNearestClinic(forceRefresh = true)
                    viewModel.loadSupportContact(forceRefresh = true)
                }
            )

            EmergencyNotice()

            SectionTitle("FAQ Cepat")
            FaqCard(
                question = "Bagaimana cara membuat booking?",
                answer = "Pilih dokter, pilih hewan, tentukan tanggal dan jam yang tersedia, lalu selesaikan tipe pembayaran."
            )
            FaqCard(
                question = "Kenapa jam tertentu tidak bisa dipilih?",
                answer = "Jam yang sudah lewat hari ini tidak dapat dipilih. Pilih jam berikutnya atau tanggal besoknya."
            )
            FaqCard(
                question = "Kenapa pembayaran saya pending?",
                answer = "Status pending berarti transaksi masih menunggu konfirmasi payment gateway. Cek kembali dari halaman Booking Saya."
            )
            FaqCard(
                question = "Di mana melihat rekam medis?",
                answer = "Rekam medis tersedia setelah konsultasi selesai dan dapat dibuka dari menu Rekam Medis atau detail booking."
            )

            SectionTitle("Laporkan Masalah")
            ReportIssueRow(
                hasWhatsApp = hasPhone,
                hasEmail = hasEmail,
                onClick = {
                    if (hasPhone) {
                        openWhatsApp(context, contact?.phone, state.reportMessage)
                    } else {
                        openClinicEmail(
                            context = context,
                            address = contact?.email,
                            subject = "Laporan masalah aplikasi" +
                                (clinicName?.let { " - $it" } ?: "")
                        )
                    }
                }
            )

            Spacer(Modifier.height(4.dp))
        }
    }
}

@Composable
private fun Header(onNavigateBack: () -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .background(PrimaryLight)
            .padding(top = 10.dp, start = 8.dp, end = 20.dp, bottom = 18.dp)
    ) {
        Column {
            Row(verticalAlignment = Alignment.CenterVertically) {
                IconButton(onClick = onNavigateBack) {
                    Icon(
                        Icons.Filled.ArrowBack,
                        contentDescription = "Kembali",
                        tint = OnBackground
                    )
                }
                Text(
                    "Bantuan & Dukungan",
                    color = OnBackground,
                    fontSize = 19.sp,
                    fontWeight = FontWeight.Bold
                )
            }
            Text(
                "Admin klinik membantu masalah booking, pembayaran, akun, dan kondisi darurat hewan.",
                modifier = Modifier.padding(start = 12.dp, top = 6.dp),
                color = TextSecondary,
                fontSize = 12.5.sp,
                lineHeight = 18.sp
            )
        }
    }
}

/**
 * Satu-satunya kartu kontak di halaman ini.
 *
 * Menyatukan identitas klinik terdekat, status buka/tutup, alamat, dan tiga
 * kanal (telepon, WhatsApp, email). Tidak ada nomor yang diulang di kartu
 * lain — perubahan nomor admin langsung terlihat di sini.
 */
@Composable
private fun PrimaryContactCard(
    state: HelpSupportUiState,
    clinicName: String?,
    hasPhone: Boolean,
    hasEmail: Boolean,
    onCall: () -> Unit,
    onChat: () -> Unit,
    onEmail: () -> Unit,
    onOpenDiscovery: () -> Unit,
    onRetry: () -> Unit
) {
    val isLoading = (state.isLoading || state.isLocating) &&
        state.nearestClinic == null && state.contact == null
    Surface(
        modifier = Modifier.fillMaxWidth(),
        color = Color.White,
        shape = RoundedCornerShape(24.dp),
        border = BorderStroke(1.dp, Outline)
    ) {
        Column(modifier = Modifier.padding(20.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(
                    modifier = Modifier
                        .size(46.dp)
                        .clip(RoundedCornerShape(15.dp))
                        .background(PrimaryLight),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        Icons.Filled.LocationOn,
                        contentDescription = null,
                        tint = Primary,
                        modifier = Modifier.size(23.dp)
                    )
                }
                Spacer(Modifier.width(13.dp))
                Column(Modifier.weight(1f)) {
                    Text(
                        "KLINIK TERDEKAT",
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        letterSpacing = 1.sp,
                        color = TextSecondary
                    )
                    Spacer(Modifier.height(2.dp))
                    Text(
                        clinicName ?: when {
                            isLoading -> "Memuat kontak klinik…"
                            else -> "Kontak klinik belum tersedia"
                        },
                        fontSize = 17.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }

            if (clinicName != null) {
                val meta = listOfNotNull(
                    state.nearestDistanceText,
                    state.nearestIsOpen?.let { if (it) "Buka sekarang" else "Sedang tutup" }
                ).joinToString("  •  ")
                if (meta.isNotBlank()) {
                    Spacer(Modifier.height(10.dp))
                    Text(
                        meta,
                        fontSize = 12.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Primary
                    )
                }
                state.nearestAddress?.takeIf { it.isNotBlank() }?.let { address ->
                    Spacer(Modifier.height(3.dp))
                    Text(
                        address,
                        fontSize = 12.sp,
                        lineHeight = 17.sp,
                        color = TextSecondary,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis
                    )
                }
                if (state.locationMissing) {
                    Spacer(Modifier.height(8.dp))
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            "Jarak belum dihitung.",
                            fontSize = 11.5.sp,
                            color = TextSecondary
                        )
                        TextButton(
                            onClick = onOpenDiscovery,
                            contentPadding = PaddingValues(horizontal = 6.dp, vertical = 0.dp)
                        ) {
                            Text(
                                "Atur lokasi",
                                fontSize = 11.5.sp,
                                fontWeight = FontWeight.Bold,
                                color = Primary
                            )
                        }
                    }
                }

                Spacer(Modifier.height(14.dp))
                Divider(color = Outline)
                Spacer(Modifier.height(8.dp))

                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    ContactTile(
                        icon = Icons.Filled.Call,
                        label = "Telepon",
                        enabled = hasPhone,
                        onClick = onCall
                    )
                    ContactTile(
                        icon = Icons.Filled.Chat,
                        label = "WhatsApp",
                        enabled = hasPhone,
                        onClick = onChat
                    )
                    ContactTile(
                        icon = Icons.Filled.Email,
                        label = "Email",
                        enabled = hasEmail,
                        onClick = onEmail
                    )
                }
            } else if (isLoading) {
                Spacer(Modifier.height(14.dp))
                LoadingLines()
                Spacer(Modifier.height(6.dp))
            } else {
                Spacer(Modifier.height(8.dp))
                Text(
                    when {
                        state.error != null -> state.error.orEmpty()
                        state.locationMissing ->
                            "Aktifkan lokasi agar klinik terdekat bisa ditampilkan. Untuk sementara, kontak admin klinik tetap dapat dicoba."
                        else -> "Belum ada klinik aktif yang bisa dihubungi saat ini."
                    },
                    fontSize = 12.5.sp,
                    lineHeight = 18.sp,
                    color = TextSecondary
                )
                Spacer(Modifier.height(12.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        onClick = onRetry,
                        shape = RoundedCornerShape(11.dp),
                        border = BorderStroke(1.dp, Outline),
                        contentPadding = PaddingValues(horizontal = 14.dp, vertical = 6.dp)
                    ) {
                        Text("Coba lagi", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                    }
                    TextButton(onClick = onOpenDiscovery) {
                        Text(
                            "Cari klinik",
                            fontSize = 12.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = Primary
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun RowScope.ContactTile(
    icon: ImageVector,
    label: String,
    enabled: Boolean,
    onClick: () -> Unit
) {
    Column(
        modifier = Modifier
            .weight(1f)
            .clip(RoundedCornerShape(14.dp))
            .clickable(enabled = enabled, onClick = onClick)
            .alpha(if (enabled) 1f else 0.4f)
            .padding(vertical = 10.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            modifier = Modifier
                .size(36.dp)
                .clip(CircleShape)
                .background(PrimaryLight),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                icon,
                contentDescription = null,
                tint = Primary,
                modifier = Modifier.size(18.dp)
            )
        }
        Spacer(Modifier.height(6.dp))
        Text(
            label,
            fontSize = 11.5.sp,
            fontWeight = FontWeight.SemiBold,
            color = OnBackground
        )
    }
}

/**
 * Panel darurat sengaja TIDAK memuat tombol telepon/chat lagi.
 *
 * Semua kanal sudah ada di kartu kontak di atas; mengulang tombol yang sama
 * membuat pengguna ragu mana yang harus ditekan. Panel ini menjelaskan kapan
 * harus segera menghubungi klinik dan apa yang tidak boleh dilakukan.
 */
@Composable
private fun EmergencyNotice() {
    Surface(
        modifier = Modifier.fillMaxWidth(),
        color = ErrorSoft,
        shape = RoundedCornerShape(20.dp),
        border = BorderStroke(1.dp, Error.copy(alpha = 0.16f))
    ) {
        Row(
            modifier = Modifier.padding(16.dp),
            verticalAlignment = Alignment.Top
        ) {
            Box(
                modifier = Modifier
                    .size(38.dp)
                    .clip(CircleShape)
                    .background(Error.copy(alpha = 0.12f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    Icons.Filled.Emergency,
                    contentDescription = null,
                    tint = Error,
                    modifier = Modifier.size(20.dp)
                )
            }
            Spacer(Modifier.width(12.dp))
            Column {
                Text(
                    "Kondisi darurat",
                    fontSize = 14.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                Spacer(Modifier.height(3.dp))
                Text(
                    "Kejang, sesak napas, perdarahan, atau menelan racun? Hubungi klinik lewat Telepon/WhatsApp di kartu atas sebelum berangkat. Jangan beri makan atau minum paksa bila hewan tidak sadar.",
                    fontSize = 12.sp,
                    lineHeight = 18.sp,
                    color = TextSecondary
                )
            }
        }
    }
}

@Composable
private fun ReportIssueRow(
    hasWhatsApp: Boolean,
    hasEmail: Boolean,
    onClick: () -> Unit
) {
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(20.dp))
            .clickable(enabled = hasWhatsApp || hasEmail, onClick = onClick),
        color = WarningSoft.copy(alpha = 0.55f),
        shape = RoundedCornerShape(20.dp)
    ) {
        Row(
            modifier = Modifier.padding(16.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .size(42.dp)
                    .clip(CircleShape)
                    .background(WarningDeep.copy(alpha = 0.14f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.BugReport, contentDescription = null, tint = WarningDeep)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    "Laporkan bug",
                    fontWeight = FontWeight.Bold,
                    color = OnBackground,
                    fontSize = 14.sp
                )
                Text(
                    if (hasWhatsApp) "Kirim kronologi singkat lewat WhatsApp admin klinik."
                    else "Kirim kronologi dan screenshot melalui email klinik.",
                    color = TextSecondary,
                    fontSize = 12.sp
                )
            }
            Icon(Icons.Filled.ExpandMore, contentDescription = null, tint = TextSecondary)
        }
    }
}

@Composable
private fun SectionTitle(text: String) {
    Text(
        text,
        modifier = Modifier.padding(top = 4.dp),
        fontSize = 16.sp,
        fontWeight = FontWeight.Bold,
        color = OnBackground
    )
}

@Composable
private fun FaqCard(question: String, answer: String) {
    var expanded by remember { mutableStateOf(false) }
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(18.dp))
            .clickable { expanded = !expanded },
        color = Color.White,
        shape = RoundedCornerShape(18.dp),
        border = BorderStroke(1.dp, Outline.copy(alpha = 0.7f))
    ) {
        Column(Modifier.padding(15.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(
                    Icons.Filled.HelpOutline,
                    contentDescription = null,
                    tint = Primary,
                    modifier = Modifier.size(19.dp)
                )
                Spacer(Modifier.width(10.dp))
                Text(
                    question,
                    modifier = Modifier.weight(1f),
                    fontSize = 13.5.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = OnBackground
                )
                Icon(
                    Icons.Filled.ExpandMore,
                    contentDescription = null,
                    tint = TextSecondary,
                    modifier = Modifier.size(18.dp)
                )
            }
            if (expanded) {
                Spacer(Modifier.height(10.dp))
                Divider(color = Outline)
                Spacer(Modifier.height(10.dp))
                Text(answer, fontSize = 12.5.sp, lineHeight = 19.sp, color = TextSecondary)
            }
        }
    }
}

@Composable
private fun LoadingLines() {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        listOf(0.5f, 0.85f, 0.65f).forEach { fraction ->
            Box(
                modifier = Modifier
                    .fillMaxWidth(fraction)
                    .height(10.dp)
                    .clip(CircleShape)
                    .background(PrimaryLight)
            )
        }
    }
}
