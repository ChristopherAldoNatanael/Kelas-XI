package com.christopheraldoo.petheal.ui.screens.notification

import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.TextSecondary

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.asPaddingValues
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Alarm
import androidx.compose.material.icons.filled.Biotech
import androidx.compose.material.icons.filled.Chat
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.EventAvailable
import androidx.compose.material.icons.filled.FamilyRestroom
import androidx.compose.material.icons.filled.HealthAndSafety
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.ShoppingBag
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material.icons.filled.Vaccines
import androidx.compose.material.icons.outlined.DeleteSweep
import androidx.compose.material.icons.outlined.NotificationsNone
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.model.AppNotification
import com.christopheraldoo.petheal.ui.components.EmptyNotificationsState
import com.christopheraldoo.petheal.ui.components.SkeletonText
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.concurrent.TimeUnit
import com.christopheraldoo.petheal.ui.theme.AccentViolet
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.Info
import com.christopheraldoo.petheal.ui.theme.Secondary
import com.christopheraldoo.petheal.ui.theme.InfoSoft
import kotlinx.coroutines.launch
import com.christopheraldoo.petheal.ui.theme.Brand


@Composable
fun NotificationsScreen(
    onNavigateBack: () -> Unit,
    onOpenBooking: (Int) -> Unit = {},
    onOpenMedicalRecord: (Int) -> Unit = {},
    onOpenLabResults: () -> Unit = {},
    onOpenChat: (Int) -> Unit = {},
    onOpenPet: (Int) -> Unit = {},
    onOpenDoctor: (Int) -> Unit = {},
    onOpenServiceRequest: (Int) -> Unit = {},
    onOpenPetShopOrder: (Int) -> Unit = {},
    onOpenBookings: () -> Unit = {},
    onOpenPets: () -> Unit = {},
    onOpenCaregivers: () -> Unit = {},
    onOpenDevicesSecurity: () -> Unit = {},
    viewModel: NotificationsViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsStateLifecycleAware()
    var showClearDialog by remember { mutableStateOf(false) }
    val unreadCount = uiState.notifications.count { !it.isRead }

    // Read state changes per item tap (see onClick below). Never bulk-mark
    // on open: the unread badge must reflect what the user actually opened.

    if (showClearDialog) {
        AlertDialog(
            onDismissRequest = { showClearDialog = false },
            containerColor = Brand.card,
            title = { Text("Hapus Semua Notifikasi", color = Brand.textPrimary, fontWeight = FontWeight.Bold) },
            text = { Text("Tindakan ini menghapus seluruh notifikasi secara permanen.", color = TextSecondary, fontSize = 14.sp) },
            confirmButton = {
                TextButton(onClick = {
                    viewModel.clearAll()
                    showClearDialog = false
                }) {
                    Text("Hapus", color = Error, fontWeight = FontWeight.SemiBold)
                }
            },
            dismissButton = {
                TextButton(onClick = { showClearDialog = false }) {
                    Text("Batal", color = TextSecondary)
                }
            }
        )
    }

    val snackbarHostState = remember { SnackbarHostState() }
    val scope = rememberCoroutineScope()

    Box(modifier = Modifier.fillMaxSize()) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(Brand.page)
        ) {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(PrimaryLight)
                    .statusBarsPadding()
                    .padding(top = 8.dp, start = 8.dp, end = 16.dp, bottom = 18.dp)
            ) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconButton(onClick = onNavigateBack) {
                        Icon(Icons.Filled.ArrowBack, contentDescription = "Kembali", tint = Brand.textPrimary)
                    }
                    Column(modifier = Modifier.weight(1f)) {
                        Text("Pusat Notifikasi", color = Brand.textPrimary, fontSize = 19.sp, fontWeight = FontWeight.Bold)
                        Text(
                            text = if (uiState.notifications.isEmpty()) "Pemberitahuan booking, pembayaran, dan perawatan" else "${uiState.notifications.size} notifikasi / $unreadCount belum dibaca",
                            color = TextSecondary,
                            fontSize = 12.sp
                        )
                    }
                    if (uiState.notifications.isNotEmpty()) {
                        IconButton(onClick = { showClearDialog = true }) {
                            Icon(Icons.Outlined.DeleteSweep, contentDescription = "Hapus semua notifikasi", tint = TextSecondary)
                        }
                    }
                }
                Spacer(Modifier.height(14.dp))
                Row(
                    modifier = Modifier.padding(start = 48.dp),
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    NotificationMetric("Belum dibaca", unreadCount.toString(), Brand.primary, Modifier.weight(1f))
                    NotificationMetric("Total", uiState.notifications.size.toString(), Secondary, Modifier.weight(1f))
                }
            }

            Divider(color = Brand.border, thickness = 0.5.dp)

            when {
                uiState.isLoading -> {
                    Column(
                        modifier = Modifier.padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        repeat(5) { NotificationSkeletonCard() }
                    }
                }
                uiState.notifications.isEmpty() && uiState.syncError != null -> {
                    com.christopheraldoo.petheal.ui.components.ErrorState(
                        title = "Gagal memuat notifikasi",
                        message = uiState.syncError ?: "Periksa koneksi internet Anda lalu coba lagi.",
                        primaryActionText = "Coba Lagi",
                        onPrimaryActionClick = { viewModel.refresh() },
                        secondaryActionText = "Kembali",
                        onSecondaryActionClick = onNavigateBack
                    )
                }
                uiState.notifications.isEmpty() -> {
                    EmptyNotificationsState()
                }
                else -> {
                    if (uiState.syncError != null) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(horizontal = 16.dp, vertical = 8.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Text(
                                "Gagal menyinkronkan yang terbaru. Menampilkan data tersimpan.",
                                color = TextSecondary,
                                fontSize = 12.sp,
                                modifier = Modifier.weight(1f)
                            )
                            TextButton(onClick = { viewModel.refresh() }) {
                                Text("Coba Lagi", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                            }
                        }
                    }
                    LazyColumn(
                        contentPadding = PaddingValues(
                            start = 16.dp,
                            top = 14.dp,
                            end = 16.dp,
                            // Item terakhir harus bisa dibaca penuh di atas gesture bar.
                            bottom = 14.dp + WindowInsets.navigationBars
                                .asPaddingValues()
                                .calculateBottomPadding()
                        ),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        items(items = uiState.notifications, key = { it.id }) { notif ->
                            // Tujuan ditentukan dari id yang paling spesifik lebih
                            // dulu (rekam medis > booking > hewan > dokter), baru
                            // fallback ke daftar berdasarkan jenis notifikasi.
                            // Bila sama sekali tidak ada tujuan (mis. pengumuman
                            // promo), tap tetap menandai "dibaca" tetapi pengguna
                            // diberi penjelasan lewat snackbar — bukan tap yang
                            // diam tanpa reaksi apa pun.
                            val recordId = notif.medicalRecordId
                            val bookingId = notif.bookingId
                            val petId = notif.petId
                            val doctorId = notif.doctorId
                            val serviceRequestId = notif.serviceRequestId
                            val petShopOrderId = notif.petShopOrderId
                            val target: (() -> Unit)? = when {
                                serviceRequestId != null -> ({ onOpenServiceRequest(serviceRequestId) })
                                petShopOrderId != null -> ({ onOpenPetShopOrder(petShopOrderId) })
                                notif.type == "caregiver_care_plan" && petId != null ->
                                    ({ onOpenPet(petId) })
                                notif.type.startsWith("caregiver") -> ({ onOpenCaregivers() })
                                notif.type == "lab_result_ready" -> ({ onOpenLabResults() })
                                notif.type == "chat_message" && notif.conversationId != null -> ({
                                    onOpenChat(notif.conversationId!!)
                                })
                                recordId != null -> ({ onOpenMedicalRecord(recordId) })
                                bookingId != null -> ({ onOpenBooking(bookingId) })
                                petId != null -> ({ onOpenPet(petId) })
                                doctorId != null -> ({ onOpenDoctor(doctorId) })
                                notif.type == "booking_status" ||
                                    notif.type == "booking_reminder" ||
                                    notif.type == "payment_reminder" -> ({ onOpenBookings() })
                                notif.type == "vaccination_reminder" -> ({ onOpenPets() })
                                // Peringatan keamanan dibuat server (login perangkat
                                // baru, banyak IP, percobaan masuk gagal). Tujuan
                                // satu-satunya adalah layar Perangkat & Keamanan.
                                notif.type == "security" -> ({ onOpenDevicesSecurity() })
                                else -> null
                            }
                            NotificationCard(
                                notification = notif,
                                onClick = {
                                    viewModel.markRead(notif.id)
                                    if (target != null) {
                                        target()
                                    } else {
                                        scope.launch {
                                            // Ketukan berulang tidak boleh menumpuk
                                            // antrean snackbar.
                                            snackbarHostState.currentSnackbarData?.dismiss()
                                            snackbarHostState.showSnackbar(
                                                "Notifikasi ini hanya informasi, tidak ada halaman tujuan."
                                            )
                                        }
                                    }
                                }
                            )
                        }
                        item { Spacer(Modifier.height(80.dp)) }
                    }
                }
            }
        }

        SnackbarHost(
            hostState = snackbarHostState,
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .navigationBarsPadding()
                .padding(16.dp)
        )
    }
}

@Composable
private fun NotificationMetric(label: String, value: String, accent: Color, modifier: Modifier = Modifier) {
    Surface(modifier = modifier, shape = RoundedCornerShape(18.dp), color = Color.White) {
        Column(Modifier.padding(horizontal = 14.dp, vertical = 12.dp)) {
            Text(value, color = Brand.textPrimary, fontSize = 20.sp, fontWeight = FontWeight.Bold)
            Text(label, color = accent, fontSize = 11.sp, fontWeight = FontWeight.SemiBold)
        }
    }
}

@Composable
private fun NotificationCard(notification: AppNotification, onClick: () -> Unit) {
    val bgColor by animateColorAsState(
        targetValue = if (notification.isRead) Brand.card else Brand.primarySoft,
        animationSpec = tween(300),
        label = "notif_bg"
    )

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(20.dp))
            .background(bgColor)
            .border(
                width = 1.dp,
                color = if (notification.isRead) Brand.border else Brand.primary.copy(alpha = 0.35f),
                shape = RoundedCornerShape(20.dp)
            )
            .clickable(onClick = onClick)
            .padding(16.dp),
        verticalAlignment = Alignment.Top
    ) {
        Box(
            modifier = Modifier
                .size(46.dp)
                .clip(RoundedCornerShape(16.dp))
                .background(notificationIconBg(notification.type)),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = notificationIcon(notification.type),
                contentDescription = null,
                tint = notificationIconTint(notification.type),
                modifier = Modifier.size(24.dp)
            )
        }

        Spacer(Modifier.width(12.dp))

        Column(modifier = Modifier.weight(1f)) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = notification.title,
                    color = Brand.textPrimary,
                    fontSize = 15.sp,
                    fontWeight = FontWeight.SemiBold,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f)
                )
                Spacer(Modifier.width(8.dp))
                Text(formatTimestamp(notification.timestamp), color = TextSecondary, fontSize = 11.sp)
            }

            Spacer(Modifier.height(5.dp))

            Text(
                text = notification.body,
                color = TextSecondary,
                fontSize = 13.sp,
                maxLines = 3,
                overflow = TextOverflow.Ellipsis,
                lineHeight = 19.sp
            )

            if (!notification.isRead) {
                Spacer(Modifier.height(8.dp))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(
                        modifier = Modifier
                            .size(7.dp)
                            .clip(CircleShape)
                            .background(Brand.primary)
                    )
                    Spacer(Modifier.width(6.dp))
                    Text("Belum dibaca", color = Brand.primary, fontSize = 11.sp, fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

@Composable
private fun NotificationSkeletonCard() {
    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .height(96.dp),
        shape = RoundedCornerShape(20.dp),
        color = Color.White
    ) {
        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(44.dp).clip(RoundedCornerShape(16.dp)).background(Brand.border))
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                SkeletonText(lines = 1)
                SkeletonText(lines = 2)
            }
        }
    }
}

private fun notificationIcon(type: String): ImageVector = when (type) {
    "booking_status" -> Icons.Filled.EventAvailable
    "booking_reminder" -> Icons.Filled.Alarm
    "vaccination_reminder" -> Icons.Filled.Vaccines
    "service_request" -> Icons.Filled.SupportAgent
    "pet_shop_order" -> Icons.Filled.ShoppingBag
    "medical_record_ready" -> Icons.Filled.EventAvailable
    "lab_result_ready" -> Icons.Filled.Biotech
    "chat_message" -> Icons.Filled.Chat
    "caregiver_invitation", "caregiver_update" -> Icons.Filled.FamilyRestroom
    "caregiver_care_plan" -> Icons.Filled.HealthAndSafety
    else -> Icons.Filled.Notifications
}

private fun notificationIconBg(type: String): Color = when (type) {
    "booking_status" -> PrimaryLight
    "booking_reminder" -> InfoSoft
    "vaccination_reminder" -> AccentViolet.copy(alpha = 0.12f)
    "service_request" -> InfoSoft
    "pet_shop_order" -> PrimaryLight
    "medical_record_ready" -> PrimaryLight
    "lab_result_ready" -> InfoSoft
    "chat_message" -> PrimaryLight
    "caregiver_invitation", "caregiver_update" -> Primary
    "caregiver_care_plan" -> PrimaryLight
    else -> Color.White
}

private fun notificationIconTint(type: String): Color = when (type) {
    "booking_status" -> Primary
    "booking_reminder" -> Info
    "vaccination_reminder" -> AccentViolet
    "service_request" -> Info
    "pet_shop_order" -> Primary
    "medical_record_ready" -> Primary
    "lab_result_ready" -> Info
    "chat_message" -> Primary
    "caregiver_invitation", "caregiver_update" -> Primary
    else -> TextSecondary
}

private fun formatTimestamp(epochMs: Long): String {
    val now = System.currentTimeMillis()
    val diff = now - epochMs

    return when {
        diff < TimeUnit.MINUTES.toMillis(1) -> "Just now"
        diff < TimeUnit.HOURS.toMillis(1) -> "${TimeUnit.MILLISECONDS.toMinutes(diff)}m ago"
        diff < TimeUnit.HOURS.toMillis(24) -> "${TimeUnit.MILLISECONDS.toHours(diff)}h ago"
        diff < TimeUnit.DAYS.toMillis(7) -> "${TimeUnit.MILLISECONDS.toDays(diff)}d ago"
        else -> SimpleDateFormat("dd MMM", Locale.getDefault()).format(Date(epochMs))
    }
}
