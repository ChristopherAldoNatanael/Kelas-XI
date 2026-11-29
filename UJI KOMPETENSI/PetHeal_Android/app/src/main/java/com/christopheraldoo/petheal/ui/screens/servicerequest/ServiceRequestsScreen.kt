package com.christopheraldoo.petheal.ui.screens.servicerequest

import android.net.Uri
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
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
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Description
import androidx.compose.material.icons.filled.ErrorOutline
import androidx.compose.material.icons.filled.LocalHospital
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material.icons.filled.Send
import androidx.compose.material.icons.filled.SupportAgent
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.model.Pet
import com.christopheraldoo.petheal.data.model.ServiceRequest
import com.christopheraldoo.petheal.data.model.ServiceRequestOffer
import coil.compose.AsyncImage
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody
import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.InfoSoft
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Success
import com.christopheraldoo.petheal.ui.theme.SuccessSoft
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.theme.WarningText
import com.christopheraldoo.petheal.util.speciesLabelOf
import com.christopheraldoo.petheal.ui.theme.SuccessDeep
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale
import com.christopheraldoo.petheal.ui.components.Dimens
import androidx.compose.foundation.layout.heightIn
import com.christopheraldoo.petheal.ui.theme.Brand


private val idLocale = Locale("id", "ID")
private val shortDate = DateTimeFormatter.ofPattern("d MMM", idLocale)
private val weekdayShort = DateTimeFormatter.ofPattern("EEE", idLocale)
private val longDate = DateTimeFormatter.ofPattern("d MMMM yyyy", idLocale)

/** Format jam 24 jam yang sama dengan aturan validasi backend. */
private val TIME_PATTERN = Regex("^([01]\\d|2[0-3]):[0-5]\\d$")

/**
 * Permintaan layanan: daftar, detail penawaran, dan form pengajuan.
 *
 * Satu layar untuk tiga keadaan (daftar → detail → form) supaya pemilik tidak
 * kehilangan konteks saat menerima penawaran dari notifikasi. Tidak ada
 * tombol yang membuat booking sebelum penawaran disetujui.
 */
@Composable
fun ServiceRequestsScreen(
    onNavigateBack: () -> Unit,
    openId: Int? = null,
    petId: Int? = null,
    clinicSlug: String? = null,
    medicalRecordId: Int? = null,
    initialNeedType: String? = null,
    onNavigateToBooking: (Int) -> Unit = {},
    viewModel: ServiceRequestsViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()

    LaunchedEffect(Unit) {
        viewModel.init(openId, petId, clinicSlug, medicalRecordId, initialNeedType)
    }

    val onBack = {
        when {
            state.showForm -> viewModel.closeForm()
            state.detail != null -> viewModel.closeDetail()
            else -> onNavigateBack()
        }
    }

    Column(Modifier.fillMaxSize().background(Brand.page)) {
        Surface(color = Brand.card) {
            Column {
                Row(
                    Modifier.fillMaxWidth().statusBarsPadding().padding(start = 8.dp, end = 16.dp, top = 8.dp, bottom = 8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    IconButton(onClick = onBack) {
                        Icon(Icons.Filled.ArrowBack, contentDescription = "Kembali", tint = Brand.textPrimary)
                    }
                    Column(Modifier.weight(1f)) {
                        Text(
                            when {
                                state.showForm -> "Ajukan Layanan Lain"
                                state.detail != null -> "Detail Permintaan"
                                else -> "Permintaan Layanan"
                            },
                            color = Brand.textPrimary,
                            fontSize = 18.sp,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            if (state.showForm) "Klinik akan meninjau kebutuhan Anda"
                            else "Kontrol & layanan khusus",
                            color = Brand.textSecondary,
                            fontSize = 12.sp
                        )
                    }
                    if (!state.showForm && state.detail == null) {
                        TextButton(onClick = { viewModel.openForm() }) {
                            Text("Ajukan", color = Brand.primary, fontWeight = FontWeight.Bold)
                        }
                    }
                }
                Divider(color = Outline, thickness = 0.5.dp)
            }
        }

        state.submitMessage?.let { message ->
            Banner(message = message, tone = Tone.SUCCESS, onDismiss = viewModel::clearMessages)
        }
        state.actionMessage?.let { message ->
            Banner(message = message, tone = Tone.SUCCESS, onDismiss = viewModel::clearMessages)
        }
        state.actionError?.let { message ->
            Banner(message = message, tone = Tone.ERROR, onDismiss = viewModel::clearMessages)
        }

        when {
            state.showForm -> ServiceRequestForm(
                state = state,
                viewModel = viewModel,
                modifier = Modifier.weight(1f)
            )
            state.detail != null -> ServiceRequestDetail(
                request = state.detail!!,
                isDetailLoading = state.isDetailLoading,
                actionInProgressId = state.actionInProgressId,
                onAccept = viewModel::acceptOffer,
                onReject = viewModel::rejectOffer,
                onCancel = { id, reason -> viewModel.cancelRequest(id, reason) },
                onOpenBooking = onNavigateToBooking,
                isUploadingAttachment = state.isUploadingAttachment,
                attachmentMessage = state.attachmentMessage,
                attachmentError = state.attachmentError,
                onUploadPhoto = { part ->
                    state.detail?.id?.let { viewModel.uploadAttachment(it, part) }
                },
                onDismissAttachmentNotice = viewModel::clearAttachmentNotice
            )
            else -> ServiceRequestList(
                state = state,
                onRefresh = viewModel::loadRequests,
                onDismissError = viewModel::clearError,
                onOpen = viewModel::loadDetail,
                onCreate = { viewModel.openForm() }
            )
        }
    }
}

private enum class Tone { SUCCESS, ERROR }

@Composable
private fun Banner(message: String, tone: Tone, onDismiss: (() -> Unit)? = null) {
    val (bg, fg) = when (tone) {
        Tone.SUCCESS -> SuccessSoft to SuccessDeep
        Tone.ERROR -> ErrorSoft to Error
    }
    Row(
        Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp)
            .clip(RoundedCornerShape(14.dp)).background(bg).padding(horizontal = 14.dp, vertical = 10.dp),
        horizontalArrangement = Arrangement.spacedBy(10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(message, modifier = Modifier.weight(1f), color = fg, fontSize = 12.sp, lineHeight = 17.sp)
        if (onDismiss != null) {
            TextButton(onClick = onDismiss, contentPadding = PaddingValues(0.dp)) {
                Text("Tutup", color = fg, fontSize = 11.sp, fontWeight = FontWeight.Bold)
            }
        }
    }
}

@Composable
private fun ServiceRequestList(
    state: ServiceRequestsUiState,
    onRefresh: () -> Unit,
    onDismissError: () -> Unit,
    onOpen: (Int) -> Unit,
    onCreate: () -> Unit
) {
    when {
        state.isLoading && state.requests.isEmpty() -> LoadingBlock("Memuat permintaan…")
        state.error != null && state.requests.isEmpty() -> ErrorBlock(state.error, onRefresh)
        state.requests.isEmpty() -> EmptyRequests(onCreate)
        else -> LazyColumn(
            contentPadding = PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            item {
                Surface(
                    shape = RoundedCornerShape(18.dp),
                    color = PrimaryLight,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Row(Modifier.padding(16.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        Icon(Icons.Filled.SupportAgent, null, tint = Brand.primary, modifier = Modifier.size(22.dp))
                        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                            Text("Butuh layanan yang belum tersedia?", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
                            Text(
                                "Ajukan permintaan dan klinik akan meninjau, lalu mengirim penawaran biaya dan jadwal.",
                                fontSize = 12.sp,
                                color = Brand.textSecondary,
                                lineHeight = 17.sp
                            )
                            TextButton(onClick = onCreate, contentPadding = PaddingValues(0.dp)) {
                                Text("Ajukan Layanan Lain", color = Brand.primary, fontWeight = FontWeight.Bold, fontSize = 12.sp)
                            }
                        }
                    }
                }
            }

            // Daftar sudah tampil (mungkin dari cache); galat hanya perlu
            // ditutup, bukan memicu permintaan ulang diam-diam.
            if (state.error != null) {
                item { Banner(state.error, Tone.ERROR, onDismiss = onDismissError) }
            }

            items(state.requests, key = { it.id ?: it.hashCode() }) { request ->
                ServiceRequestCard(request) { request.id?.let(onOpen) }
            }
        }
    }
}

@Composable
private fun ServiceRequestCard(request: ServiceRequest, onClick: () -> Unit) {
    val (bg, fg) = statusColors(request.status)
    Surface(
        shape = RoundedCornerShape(18.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Outline),
        modifier = Modifier.fillMaxWidth().clickable(onClick = onClick)
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text(request.code ?: "Permintaan", fontSize = 13.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
                Surface(shape = RoundedCornerShape(999.dp), color = bg) {
                    Text(
                        request.statusLabel ?: request.status.orEmpty(),
                        color = fg,
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        modifier = Modifier.padding(horizontal = 9.dp, vertical = 4.dp)
                    )
                }
            }
            Text(
                buildString {
                    append(request.pet?.name ?: "Hewan")
                    request.clinic?.name?.let { append(" · $it") }
                },
                fontSize = 13.sp,
                fontWeight = FontWeight.SemiBold,
                color = Brand.textPrimary,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            Text(request.needTypeLabel ?: "", fontSize = 11.sp, color = Brand.textSecondary)
            request.complaint?.takeIf { it.isNotBlank() }?.let {
                Text(it, fontSize = 12.sp, color = Brand.textSecondary, maxLines = 2, overflow = TextOverflow.Ellipsis, lineHeight = 17.sp)
            }
            if (request.offer != null && request.canRespond) {
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Filled.CheckCircle, null, tint = Brand.primary, modifier = Modifier.size(14.dp))
                    Text("Penawaran menunggu persetujuan Anda", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = Brand.primary)
                }
            }
        }
    }
}

@Composable
private fun EmptyRequests(onCreate: () -> Unit) {
    Column(
        Modifier.fillMaxSize().padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Box(Modifier.size(72.dp).clip(CircleShape).background(PrimaryLight), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.Description, null, tint = Brand.primary, modifier = Modifier.size(34.dp))
        }
        Spacer(Modifier.height(14.dp))
        Text("Belum ada permintaan layanan", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
        Spacer(Modifier.height(6.dp))
        Text(
            "Ajukan layanan yang belum ada di katalog klinik — mis. pemeriksaan khusus atau kontrol lanjutan.",
            fontSize = 13.sp,
            color = Brand.textSecondary,
            textAlign = TextAlign.Center,
            lineHeight = 18.sp
        )
        Spacer(Modifier.height(18.dp))
        Button(
            onClick = onCreate,
            shape = RoundedCornerShape(14.dp),
            colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
        ) {
            Text("Ajukan Layanan Lain", fontWeight = FontWeight.SemiBold)
        }
    }
}

@Composable
private fun ServiceRequestDetail(
    request: ServiceRequest,
    isDetailLoading: Boolean,
    actionInProgressId: Int?,
    onAccept: (Int, String?) -> Unit,
    onReject: (Int, String?) -> Unit,
    onCancel: (Int, String?) -> Unit = { _, _ -> },
    onOpenBooking: (Int) -> Unit,
    isUploadingAttachment: Boolean = false,
    attachmentMessage: String? = null,
    attachmentError: String? = null,
    onUploadPhoto: (MultipartBody.Part) -> Unit = {},
    onDismissAttachmentNotice: () -> Unit = {}
) {
    var confirmAccept by remember { mutableStateOf(false) }
    var confirmReject by remember { mutableStateOf(false) }
    var confirmCancel by remember { mutableStateOf(false) }
    val busy = actionInProgressId != null
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val photoPicker = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.GetContent()
    ) { uri ->
        if (uri == null) return@rememberLauncherForActivityResult
        scope.launch {
            val part = withContext(Dispatchers.IO) {
                runCatching {
                    val bytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() }
                        ?: return@runCatching null
                    val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
                    val ext = when {
                        mime.contains("png") -> "png"
                        mime.contains("webp") -> "webp"
                        else -> "jpg"
                    }
                    MultipartBody.Part.createFormData(
                        "photo",
                        "foto-permintaan.$ext",
                        bytes.toRequestBody(mime.toMediaType())
                    )
                }.getOrNull()
            }
            part?.let(onUploadPhoto)
        }
    }

    LazyColumn(
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp)
    ) {
        item {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(request.code ?: "", fontSize = 13.sp, fontWeight = FontWeight.Bold, color = Brand.textSecondary)
                Text(
                    request.needTypeLabel ?: "Permintaan layanan",
                    fontSize = 20.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.textPrimary
                )
                Text(request.statusLabel ?: request.status.orEmpty(), fontSize = 12.sp, color = statusColors(request.status).second, fontWeight = FontWeight.SemiBold)
            }
        }

        item {
            Surface(shape = RoundedCornerShape(18.dp), color = Brand.card, border = BorderStroke(1.dp, Outline), modifier = Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    InfoRow(Icons.Filled.Pets, request.pet?.name ?: "Hewan")
                    InfoRow(Icons.Filled.LocalHospital, request.clinic?.name ?: "Klinik")
                    request.preferredDate?.let { date ->
                        InfoRow(
                            Icons.Filled.Schedule,
                            "Preferensi: $date${request.preferredTime?.let { " · $it" } ?: ""}"
                        )
                    }
                    request.doctor?.name?.let { InfoRow(Icons.Filled.SupportAgent, "Dokter rujukan: $it") }
                }
            }
        }

        item {
            Surface(shape = RoundedCornerShape(18.dp), color = Brand.card, border = BorderStroke(1.dp, Outline), modifier = Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text("Keluhan / kebutuhan", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Brand.textSecondary)
                    Text(request.complaint ?: "-", fontSize = 14.sp, color = Brand.textPrimary, lineHeight = 20.sp)
                }
            }
        }

        (attachmentMessage ?: attachmentError)?.let { notice ->
            item {
                Surface(
                    shape = RoundedCornerShape(14.dp),
                    color = if (attachmentError != null) ErrorSoft else SuccessSoft,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 9.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Text(
                            notice,
                            modifier = Modifier.weight(1f),
                            fontSize = 12.sp,
                            color = if (attachmentError != null) Error else SuccessDeep
                        )
                        TextButton(onClick = onDismissAttachmentNotice) {
                            Text("Tutup", fontSize = 11.sp, color = Brand.textSecondary)
                        }
                    }
                }
            }
        }

        item {
            Surface(
                shape = RoundedCornerShape(18.dp),
                color = Brand.card,
                border = BorderStroke(1.dp, Outline),
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Column(Modifier.weight(1f)) {
                            Text(
                                "Foto pendukung",
                                fontSize = 13.sp,
                                fontWeight = FontWeight.Bold,
                                color = Brand.textPrimary
                            )
                            Text(
                                "Membantu klinik menilai kondisi sebelum memberi penawaran.",
                                fontSize = 11.sp,
                                color = Brand.textSecondary
                            )
                        }
                        TextButton(
                            onClick = { photoPicker.launch("image/*") },
                            enabled = !isUploadingAttachment && request.status !in setOf(
                                "converted_to_booking", "rejected", "cancelled", "expired"
                            )
                        ) {
                            if (isUploadingAttachment) {
                                CircularProgressIndicator(
                                    modifier = Modifier.size(16.dp),
                                    strokeWidth = 2.dp,
                                    color = Brand.primary
                                )
                            } else {
                                Text("Tambah", fontWeight = FontWeight.SemiBold, color = Brand.primary)
                            }
                        }
                    }

                    if (request.attachments.isEmpty()) {
                        Text(
                            "Belum ada foto. Lampirkan maksimal 5 foto (masing-masing 5 MB).",
                            fontSize = 11.5.sp,
                            color = Brand.textTertiary
                        )
                    } else {
                        LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            items(request.attachments, key = { it.id ?: it.url.hashCode() }) { photo ->
                                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                                    AsyncImage(
                                        model = photo.url,
                                        contentDescription = photo.name ?: "Foto permintaan",
                                        contentScale = ContentScale.Crop,
                                        modifier = Modifier
                                            .size(92.dp)
                                            .clip(RoundedCornerShape(12.dp))
                                            .background(Brand.cardAlt)
                                    )
                                    Text(
                                        photo.name ?: "Foto",
                                        fontSize = 9.sp,
                                        color = Brand.textSecondary,
                                        maxLines = 1,
                                        overflow = TextOverflow.Ellipsis,
                                        modifier = Modifier.width(92.dp)
                                    )
                                }
                            }
                        }
                    }
                }
            }
        }

        request.doctorRecommendation?.takeIf { it.isNotBlank() }?.let { recommendation ->
            item {
                Surface(shape = RoundedCornerShape(18.dp), color = InfoSoft, modifier = Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text("Evaluasi dokter", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = InfoStrong)
                        Text(recommendation, fontSize = 13.sp, color = Brand.textPrimary, lineHeight = 19.sp)
                        if (request.needsFollowUp == true) {
                            Text("Kontrol lanjutan disarankan.", fontSize = 11.sp, fontWeight = FontWeight.SemiBold, color = WarningText)
                        }
                    }
                }
            }
        }

        request.offer?.let { offer ->
            item { OfferCard(offer) }
        }

        request.adminNotes?.takeIf { it.isNotBlank() }?.let { note ->
            item {
                Surface(shape = RoundedCornerShape(18.dp), color = WarningSoft, modifier = Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text("Catatan klinik", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = WarningText)
                        Text(note, fontSize = 13.sp, color = Brand.textPrimary, lineHeight = 19.sp)
                    }
                }
            }
        }

        if (isDetailLoading) {
            item { LoadingBlock("Memuat detail…") }
        }

        if (request.canCancel && request.id != null) {
            item {
                OutlinedButton(
                    onClick = { confirmCancel = true },
                    enabled = !busy,
                    modifier = Modifier.fillMaxWidth().height(46.dp),
                    shape = RoundedCornerShape(14.dp),
                    border = BorderStroke(1.dp, Error.copy(alpha = 0.45f)),
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = Error)
                ) {
                    Text("Batalkan permintaan", fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
                }
            }
        }

        if (request.canRespond && request.id != null) {
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth()) {
                    OutlinedButton(
                        onClick = { confirmReject = true },
                        enabled = !busy,
                        modifier = Modifier.weight(1f).height(48.dp),
                        shape = RoundedCornerShape(14.dp),
                        border = BorderStroke(1.dp, Error)
                    ) {
                        Text("Tolak", color = Error, fontWeight = FontWeight.SemiBold)
                    }
                    Button(
                        onClick = { confirmAccept = true },
                        enabled = !busy,
                        modifier = Modifier.weight(1.4f).height(48.dp),
                        shape = RoundedCornerShape(14.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                    ) {
                        if (busy) {
                            CircularProgressIndicator(color = Color.White, strokeWidth = 2.dp, modifier = Modifier.size(18.dp))
                        } else {
                            Text("Setujui Penawaran", fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
        }

        if (request.status == "converted_to_booking" && request.bookingId != null) {
            item {
                Surface(shape = RoundedCornerShape(18.dp), color = SuccessSoft, modifier = Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text("Booking sudah dibuat", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = SuccessDeep)
                        Text(
                            "Selesaikan pembayaran dari detail booking agar jadwal Anda terkonfirmasi.",
                            fontSize = 12.sp,
                            color = Brand.textPrimary,
                            lineHeight = 17.sp
                        )
                        Button(
                            onClick = { onOpenBooking(request.bookingId) },
                            shape = RoundedCornerShape(12.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = Brand.successDeep)
                        ) {
                            Text("Buka Booking", fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
        }
    }

    if (confirmAccept && request.id != null) {
        AlertDialog(
            onDismissRequest = { confirmAccept = false },
            title = { Text("Setujui penawaran?") },
            text = { Text("Booking akan dibuat dengan harga dan jadwal pada penawaran. Pembayaran tetap melalui alur pembayaran PetHeal.") },
            confirmButton = {
                TextButton(onClick = {
                    confirmAccept = false
                    onAccept(request.id, null)
                }) { Text("Setujui", color = Brand.primary, fontWeight = FontWeight.Bold) }
            },
            dismissButton = {
                TextButton(onClick = { confirmAccept = false }) { Text("Batal", color = Brand.textSecondary) }
            }
        )
    }

    if (confirmCancel && request.id != null) {
        AlertDialog(
            onDismissRequest = { confirmCancel = false },
            title = { Text("Batalkan permintaan?") },
            text = {
                Text(
                    "Permintaan ini akan ditutup dan tidak lagi ditinjau klinik. " +
                        "Riwayat tetap tersimpan dan Anda dapat membuat permintaan baru kapan saja."
                )
            },
            confirmButton = {
                TextButton(onClick = {
                    confirmCancel = false
                    onCancel(request.id, null)
                }) { Text("Batalkan", color = Error, fontWeight = FontWeight.Bold) }
            },
            dismissButton = {
                TextButton(onClick = { confirmCancel = false }) {
                    Text("Tutup", color = Brand.textSecondary)
                }
            }
        )
    }

    if (confirmReject && request.id != null) {
        AlertDialog(
            onDismissRequest = { confirmReject = false },
            title = { Text("Tolak penawaran?") },
            text = { Text("Tidak ada booking atau pembayaran yang dibuat. Riwayat permintaan tetap tersimpan.") },
            confirmButton = {
                TextButton(onClick = {
                    confirmReject = false
                    onReject(request.id, null)
                }) { Text("Tolak", color = Error, fontWeight = FontWeight.Bold) }
            },
            dismissButton = {
                TextButton(onClick = { confirmReject = false }) { Text("Batal", color = Brand.textSecondary) }
            }
        )
    }
}


@Composable
private fun OfferCard(offer: ServiceRequestOffer) {
    Surface(
        shape = RoundedCornerShape(18.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.35f)),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text("Penawaran Klinik", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Brand.textSecondary)
                Text(
                    if (offer.priceType == "estimate") "Estimasi biaya" else "Harga final",
                    fontSize = 10.sp,
                    fontWeight = FontWeight.Bold,
                    color = if (offer.priceType == "estimate") WarningText else SuccessDeep
                )
            }
            Text(offer.serviceName ?: "Layanan", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = Brand.textPrimary)
            offer.description?.takeIf { it.isNotBlank() }?.let {
                Text(it, fontSize = 12.sp, color = Brand.textSecondary, lineHeight = 17.sp)
            }
            offer.price?.let { price ->
                Text(
                    "Rp ${"%,.0f".format(price).replace(',', '.')}",
                    fontSize = 18.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.textPrimary
                )
            }
            if (offer.priceType == "estimate") {
                Text(
                    "Biaya akhir dapat berubah setelah pemeriksaan dan akan dikomunikasikan sebelum tindakan tambahan.",
                    fontSize = 11.sp,
                    color = WarningText,
                    lineHeight = 16.sp
                )
            }
            offer.doctorName?.let { InfoRow(Icons.Filled.SupportAgent, it) }
            if (offer.scheduleDate != null) {
                InfoRow(Icons.Filled.Schedule, "${offer.scheduleDate} · ${offer.scheduleTime ?: "-"}")
            }
            offer.durationMinutes?.let { InfoRow(Icons.Filled.Schedule, "Perkiraan $it menit") }
            offer.validUntil?.take(10)?.let { InfoRow(Icons.Filled.Schedule, "Berlaku sampai $it") }
            offer.notes?.takeIf { it.isNotBlank() }?.let {
                Text(it, fontSize = 12.sp, color = Brand.textSecondary, lineHeight = 17.sp)
            }
        }
    }
}

@Composable
private fun InfoRow(icon: androidx.compose.ui.graphics.vector.ImageVector, text: String) {
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
        Icon(icon, null, tint = Brand.textSecondary, modifier = Modifier.size(15.dp))
        Text(text, fontSize = 12.sp, color = Brand.textPrimary, maxLines = 2, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
private fun ServiceRequestForm(
    state: ServiceRequestsUiState,
    viewModel: ServiceRequestsViewModel,
    modifier: Modifier = Modifier
) {
    if (state.isLoadingForm) {
        Column(modifier.fillMaxWidth()) { LoadingBlock("Menyiapkan form…") }
        return
    }

    val dateOptions = remember {
        (0..6).map { offset ->
            val date = LocalDate.now().plusDays(offset.toLong())
            val label = when (offset) {
                0 -> "Hari ini"
                1 -> "Besok"
                else -> date.format(weekdayShort)
            }
            Triple(label, date.format(shortDate), date)
        }
    }

    val selectedClinicName = remember(state.clinics, state.selectedClinicId) {
        state.clinics.firstOrNull { it.id == state.selectedClinicId }?.name
    }
    val selectedPetName = remember(state.pets, state.selectedPetId) {
        state.pets.firstOrNull { it.id == state.selectedPetId }?.name
    }

    // Foto dipilih sebelum permintaan dibuat, lalu diunggah setelah server
    // mengembalikan id permintaan. Dengan begitu pemilik tidak perlu membuka
    // detail dulu hanya untuk melampirkan foto.
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val draftPhotos = remember { mutableStateListOf<Uri>() }
    var photoNotice by remember { mutableStateOf<String?>(null) }
    var isPreparingPhotos by remember { mutableStateOf(false) }

    val photoPicker = rememberLauncherForActivityResult(
        contract = ActivityResultContracts.GetMultipleContents()
    ) { uris ->
        if (uris.isEmpty()) return@rememberLauncherForActivityResult
        var skippedTooLarge = 0
        var skippedInvalid = 0

        uris.forEach { uri ->
            if (draftPhotos.size >= 5) return@forEach
            if (draftPhotos.contains(uri)) return@forEach

            val resolver = context.contentResolver
            val mime = resolver.getType(uri).orEmpty()
            if (!mime.startsWith("image/")) {
                skippedInvalid++
                return@forEach
            }

            val size = runCatching {
                resolver.openAssetFileDescriptor(uri, "r")?.use { it.length }
            }.getOrNull() ?: 0L

            if (size > 5L * 1024L * 1024L) {
                skippedTooLarge++
                return@forEach
            }

            draftPhotos.add(uri)
        }

        photoNotice = when {
            skippedTooLarge > 0 ->
                "Sebagian foto lebih dari 5 MB dan tidak ditambahkan."
            skippedInvalid > 0 ->
                "Hanya berkas gambar yang dapat dilampirkan."
            draftPhotos.size >= 5 ->
                "Maksimal 5 foto. Hapus salah satu untuk mengganti."
            else -> null
        }
    }

    // Satu sumber petunjuk di action bar: user selalu tahu apa yang menahan
    // tombol kirim, bukan menebak dari tombol yang tampak mati.
    val timeInvalid = state.preferredTime.isNotBlank() &&
        !TIME_PATTERN.matches(state.preferredTime.trim())
    val submitHint = when {
        timeInvalid -> "Format jam belum tepat — gunakan HH:mm, mis. 09:30."
        state.selectedClinicId == null -> "Pilih klinik tujuan untuk melanjutkan."
        state.selectedPetId == null -> "Pilih hewan yang kebutuhannya diajukan."
        state.complaint.trim().length < 10 -> "Jelaskan kebutuhan Anda minimal 10 karakter."
        else -> listOfNotNull(selectedPetName, selectedClinicName).joinToString(" · ")
    }

    Column(modifier.fillMaxWidth()) {
        LazyColumn(
            modifier = Modifier.weight(1f).fillMaxWidth(),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(22.dp)
        ) {
            item { FormIntro() }

            // ── 1. Klinik tujuan ─────────────────────────────────────────
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    FormSectionTitle(
                        step = "1",
                        title = "Klinik tujuan",
                        hint = "Permintaan ditinjau oleh klinik ini."
                    )
                    if (state.clinics.isEmpty()) {
                        FormNote("Belum ada klinik yang bisa dipilih.")
                    } else {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            state.clinics.forEach { clinic ->
                                SelectRow(
                                    selected = state.selectedClinicId == clinic.id,
                                    title = clinic.name ?: "Klinik",
                                    subtitle = clinic.address,
                                    icon = Icons.Filled.LocalHospital,
                                    onClick = { clinic.id?.let(viewModel::selectClinic) }
                                )
                            }
                        }
                    }
                }
            }

            // ── 2. Hewan ─────────────────────────────────────────────────
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    FormSectionTitle(
                        step = "2",
                        title = "Hewan",
                        hint = "Pilih hewan yang kebutuhannya diajukan."
                    )
                    if (state.pets.isEmpty()) {
                        FormNote("Belum ada hewan terdaftar. Tambahkan dulu di menu Hewan.")
                    } else {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            state.pets.forEach { pet: Pet ->
                                SelectRow(
                                    selected = state.selectedPetId == pet.id,
                                    title = pet.name ?: "Hewan",
                                    subtitle = speciesLabelOf(pet.species),
                                    icon = Icons.Filled.Pets,
                                    onClick = { pet.id?.let(viewModel::selectPet) }
                                )
                            }
                        }
                    }
                }
            }

            // ── 3. Jenis kebutuhan ───────────────────────────────────────
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    FormSectionTitle(step = "3", title = "Jenis kebutuhan")
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        items(SERVICE_REQUEST_NEED_TYPES) { (value, label) ->
                            SelectChip(
                                label = label,
                                selected = state.needType == value,
                                onClick = { viewModel.setNeedType(value) }
                            )
                        }
                    }
                }
            }

            // ── 4. Keluhan / kebutuhan ───────────────────────────────────
            item {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    FormSectionTitle(
                        step = "4",
                        title = "Keluhan / kebutuhan",
                        hint = "Sebutkan kondisi hewan, sejak kapan, dan layanan yang diharapkan."
                    )
                    OutlinedTextField(
                        value = state.complaint,
                        onValueChange = viewModel::setComplaint,
                        modifier = Modifier.fillMaxWidth(),
                        minLines = 4,
                        maxLines = 8,
                        placeholder = {
                            Text(
                                "Contoh: kucing tidak mau makan sejak 2 hari, ingin pemeriksaan lanjutan.",
                                fontSize = 12.sp,
                                lineHeight = 17.sp
                            )
                        },
                        shape = RoundedCornerShape(14.dp)
                    )
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.Top
                    ) {
                        val tooShort = state.complaint.isNotBlank() && state.complaint.trim().length < 10
                        Text(
                            text = if (tooShort) "Minimal 10 karakter." else "Deskripsi membantu klinik menyiapkan penawaran.",
                            color = if (tooShort) Error else Brand.textSecondary,
                            fontSize = 11.sp,
                            lineHeight = 15.sp,
                            modifier = Modifier.weight(1f)
                        )
                        Text(
                            "${state.complaint.length}/$SERVICE_REQUEST_COMPLAINT_MAX",
                            color = TextTertiary,
                            fontSize = 11.sp,
                            modifier = Modifier.padding(start = 8.dp)
                        )
                    }
                    if (state.sourceMedicalRecordId != null) {
                        Row(
                            modifier = Modifier
                                .clip(RoundedCornerShape(10.dp))
                                .background(InfoSoft)
                                .padding(horizontal = 10.dp, vertical = 6.dp),
                            horizontalArrangement = Arrangement.spacedBy(6.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                Icons.Filled.Description,
                                null,
                                tint = InfoStrong,
                                modifier = Modifier.size(13.dp)
                            )
                            Text(
                                "Terhubung dengan rekam medis #${state.sourceMedicalRecordId}",
                                fontSize = 11.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = InfoStrong
                            )
                        }
                    }
                }
            }


            // ── 6. Foto pendukung ─────────────────────────────────────────
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    FormSectionTitle(
                        step = "6",
                        title = "Foto pendukung",
                        hint = "Opsional — membantu klinik menilai kondisi sebelum memberi penawaran."
                    )
                    Surface(
                        shape = RoundedCornerShape(16.dp),
                        color = Brand.card,
                        border = BorderStroke(1.dp, Outline),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Column(
                            modifier = Modifier.padding(14.dp),
                            verticalArrangement = Arrangement.spacedBy(10.dp)
                        ) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Text(
                                    "Maksimal 5 foto · 5 MB per foto",
                                    fontSize = 11.sp,
                                    color = Brand.textSecondary,
                                    modifier = Modifier.weight(1f)
                                )
                                Text(
                                    "${draftPhotos.size}/5",
                                    fontSize = 11.sp,
                                    fontWeight = FontWeight.SemiBold,
                                    color = if (draftPhotos.size >= 5) TextTertiary else Brand.primary
                                )
                            }

                            if (draftPhotos.isEmpty()) {
                                OutlinedButton(
                                    onClick = { photoPicker.launch("image/*") },
                                    modifier = Modifier.fillMaxWidth().heightIn(min = 44.dp),
                                    shape = RoundedCornerShape(12.dp),
                                    border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.35f)),
                                    colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primary)
                                ) {
                                    Text("Pilih foto dari galeri", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                                }
                            } else {
                                LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    items(draftPhotos, key = { it.toString() }) { uri ->
                                        Box(modifier = Modifier.size(92.dp)) {
                                            AsyncImage(
                                                model = uri,
                                                contentDescription = "Foto yang akan dilampirkan",
                                                contentScale = ContentScale.Crop,
                                                modifier = Modifier
                                                    .fillMaxSize()
                                                    .clip(RoundedCornerShape(12.dp))
                                                    .background(Brand.cardAlt)
                                            )
                                            Box(
                                                modifier = Modifier
                                                    .align(Alignment.TopEnd)
                                                    .padding(4.dp)
                                                    .size(24.dp)
                                                    .clip(CircleShape)
                                                    .background(Color.Black.copy(alpha = 0.62f))
                                                    .clickable { draftPhotos.remove(uri) },
                                                contentAlignment = Alignment.Center
                                            ) {
                                                Icon(
                                                    Icons.Filled.Close,
                                                    contentDescription = "Hapus foto",
                                                    tint = Color.White,
                                                    modifier = Modifier.size(14.dp)
                                                )
                                            }
                                        }
                                    }
                                    if (draftPhotos.size < 5) {
                                        item {
                                            Surface(
                                                onClick = { photoPicker.launch("image/*") },
                                                shape = RoundedCornerShape(12.dp),
                                                color = Brand.primaryWash,
                                                border = BorderStroke(1.dp, Outline),
                                                modifier = Modifier.size(92.dp)
                                            ) {
                                                Column(
                                                    horizontalAlignment = Alignment.CenterHorizontally,
                                                    verticalArrangement = Arrangement.Center
                                                ) {
                                                    Text(
                                                        "+",
                                                        fontSize = 24.sp,
                                                        fontWeight = FontWeight.Light,
                                                        color = Brand.primary
                                                    )
                                                    Text(
                                                        "Tambah",
                                                        fontSize = 10.sp,
                                                        color = Brand.primary
                                                    )
                                                }
                                            }
                                        }
                                    }
                                }
                            }

                            photoNotice?.let { notice ->
                                Text(
                                    notice,
                                    fontSize = 10.5.sp,
                                    lineHeight = 15.sp,
                                    color = WarningText
                                )
                            }
                        }
                    }
                }
            }

            // ── 5. Preferensi jadwal ─────────────────────────────────────
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    FormSectionTitle(
                        step = "5",
                        title = "Preferensi jadwal",
                        hint = "Opsional — klinik tetap dapat menawarkan jadwal lain."
                    )
                    LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        item {
                            DateChip(
                                label = "Kapan saja",
                                date = "Fleksibel",
                                selected = state.preferredDate == null,
                                onClick = { viewModel.setPreferredDate(null) }
                            )
                        }
                        items(dateOptions) { option ->
                            DateChip(
                                label = option.first,
                                date = option.second,
                                selected = state.preferredDate == option.third,
                                onClick = { viewModel.setPreferredDate(option.third) }
                            )
                        }
                    }
                    if (state.preferredDate != null) {
                        OutlinedTextField(
                            value = state.preferredTime,
                            onValueChange = viewModel::setPreferredTime,
                            modifier = Modifier.fillMaxWidth(),
                            singleLine = true,
                            isError = timeInvalid,
                            placeholder = { Text("mis. 10:30", fontSize = 12.sp) },
                            leadingIcon = {
                                Icon(Icons.Filled.Schedule, null, modifier = Modifier.size(18.dp))
                            },
                            shape = RoundedCornerShape(14.dp)
                        )
                        Text(
                            text = if (timeInvalid) "Format 24 jam (HH:mm), mis. 09:30 atau 16:00."
                            else "Kosongkan bila belum ada preferensi jam.",
                            color = if (timeInvalid) Error else Brand.textSecondary,
                            fontSize = 11.sp,
                            lineHeight = 15.sp
                        )
                    }
                }
            }
        }

        val submitWithPhotos: () -> Unit = {
            if (!state.isSubmitting && !isPreparingPhotos) {
                scope.launch {
                    isPreparingPhotos = true
                    val parts = withContext(Dispatchers.IO) {
                        draftPhotos.take(5).mapNotNull { uri ->
                            runCatching {
                                val resolver = context.contentResolver
                                val bytes = resolver.openInputStream(uri)?.use { it.readBytes() }
                                    ?: return@runCatching null
                                val mime = resolver.getType(uri) ?: "image/jpeg"
                                val ext = when {
                                    mime.contains("png") -> "png"
                                    mime.contains("webp") -> "webp"
                                    else -> "jpg"
                                }
                                MultipartBody.Part.createFormData(
                                    "photo",
                                    "foto-permintaan.$ext",
                                    bytes.toRequestBody(mime.toMediaType())
                                )
                            }.getOrNull()
                        }
                    }
                    isPreparingPhotos = false
                    if (parts.size < draftPhotos.size) {
                        photoNotice = "Sebagian foto gagal dibaca. Permintaan tetap dikirim."
                    }
                    viewModel.submit(parts)
                }
            }
        }

        SubmitBar(
            hint = submitHint,
            error = state.formError,
            submitting = state.isSubmitting || isPreparingPhotos,
            enabled = state.canSubmit && !timeInvalid && !isPreparingPhotos,
            onDismissError = viewModel::clearMessages,
            onSubmit = submitWithPhotos
        )
    }
}

/** Pengantar singkat: apa yang terjadi setelah permintaan dikirim. */
@Composable
private fun FormIntro() {
    Surface(shape = RoundedCornerShape(18.dp), color = PrimaryLight, modifier = Modifier.fillMaxWidth()) {
        Row(
            modifier = Modifier.padding(14.dp),
            horizontalArrangement = Arrangement.spacedBy(12.dp),
            verticalAlignment = Alignment.Top
        ) {
            Box(
                modifier = Modifier.size(36.dp).clip(CircleShape).background(Brand.card),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.SupportAgent, null, tint = Brand.primary, modifier = Modifier.size(19.dp))
            }
            Column(verticalArrangement = Arrangement.spacedBy(3.dp)) {
                Text(
                    "Bukan booking langsung",
                    fontSize = 13.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.textPrimary
                )
                Text(
                    "Klinik meninjau permintaan ini, lalu mengirim penawaran biaya dan jadwal untuk Anda setujui.",
                    fontSize = 12.sp,
                    color = Brand.textSecondary,
                    lineHeight = 17.sp
                )
            }
        }
    }
}

@Composable
private fun FormSectionTitle(step: String, title: String, hint: String? = null) {
    Column(verticalArrangement = Arrangement.spacedBy(3.dp)) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(9.dp)
        ) {
            Box(
                modifier = Modifier.size(22.dp).clip(CircleShape).background(Brand.primary.copy(alpha = 0.12f)),
                contentAlignment = Alignment.Center
            ) {
                Text(step, color = Brand.primary, fontSize = 11.sp, fontWeight = FontWeight.Bold)
            }
            Text(title, color = Brand.textPrimary, fontSize = 15.sp, fontWeight = FontWeight.Bold)
        }
        hint?.let {
            Text(
                it,
                color = Brand.textSecondary,
                fontSize = 11.sp,
                lineHeight = 15.sp,
                modifier = Modifier.padding(start = 31.dp)
            )
        }
    }
}

/** Catatan kecil untuk keadaan kosong (belum ada klinik / hewan). */
@Composable
private fun FormNote(text: String) {
    Surface(
        shape = RoundedCornerShape(12.dp),
        color = WarningSoft,
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(Icons.Filled.ErrorOutline, null, tint = WarningText, modifier = Modifier.size(15.dp))
            Text(text, color = WarningText, fontSize = 11.sp, lineHeight = 15.sp)
        }
    }
}

/**
 * Action bar tetap di bawah: satu CTA, selalu di atas navigasi sistem dan
 * keyboard, jadi tombol kirim tidak pernah tertutup gesture bar maupun IME.
 */
@Composable
private fun SubmitBar(
    hint: String,
    error: String?,
    submitting: Boolean,
    enabled: Boolean,
    onDismissError: () -> Unit,
    onSubmit: () -> Unit
) {
    Surface(color = Brand.card) {
        Column {
            Divider(color = Outline, thickness = 0.5.dp)
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .navigationBarsPadding()
                    .imePadding()
                    .padding(horizontal = 16.dp, vertical = 12.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                error?.let { message ->
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(12.dp))
                            .background(ErrorSoft)
                            .padding(start = 12.dp, end = 4.dp, top = 8.dp, bottom = 8.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(Icons.Filled.ErrorOutline, null, tint = Error, modifier = Modifier.size(16.dp))
                        Text(
                            message,
                            modifier = Modifier.weight(1f),
                            color = Error,
                            fontSize = 11.sp,
                            lineHeight = 15.sp
                        )
                        TextButton(
                            onClick = onDismissError,
                            contentPadding = PaddingValues(horizontal = 8.dp, vertical = 4.dp)
                        ) {
                            Text("Tutup", color = Error, fontSize = 11.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
                Text(
                    hint,
                    color = Brand.textSecondary,
                    fontSize = 12.sp,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
                Button(
                    onClick = onSubmit,
                    enabled = enabled,
                    modifier = Modifier.fillMaxWidth().height(52.dp),
                    shape = RoundedCornerShape(14.dp),
                    colors = ButtonDefaults.buttonColors(
                        containerColor = Brand.primary,
                        contentColor = Color.White,
                        // Saat mengirim, tombol memang nonaktif tetapi harus tetap
                        // terlihat sebagai aksi utama, bukan tombol mati kelabu.
                        disabledContainerColor = if (submitting) Brand.primary.copy(alpha = 0.75f) else Outline,
                        disabledContentColor = if (submitting) Color.White else Brand.textSecondary
                    )
                ) {
                    if (submitting) {
                        CircularProgressIndicator(
                            color = Color.White,
                            strokeWidth = 2.dp,
                            modifier = Modifier.size(18.dp)
                        )
                    } else {
                        Icon(Icons.Filled.Send, null, modifier = Modifier.size(17.dp))
                        Spacer(Modifier.width(8.dp))
                        Text("Kirim Permintaan", fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
                    }
                }
            }
        }
    }
}

@Composable
private fun SelectRow(
    selected: Boolean,
    title: String,
    subtitle: String?,
    icon: androidx.compose.ui.graphics.vector.ImageVector? = null,
    onClick: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = if (selected) PrimaryLight else Brand.card,
        border = BorderStroke(1.dp, if (selected) Brand.primary else Outline),
        modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).clickable(onClick = onClick)
    ) {
        Row(
            modifier = Modifier.padding(12.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            if (icon != null) {
                Box(
                    modifier = Modifier.size(34.dp).clip(CircleShape)
                        .background(if (selected) Brand.card else Brand.page),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        icon,
                        null,
                        tint = if (selected) Brand.primary else Brand.textSecondary,
                        modifier = Modifier.size(18.dp)
                    )
                }
            }
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(1.dp)) {
                Text(
                    title,
                    fontSize = 14.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = Brand.textPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                subtitle?.takeIf { it.isNotBlank() }?.let {
                    Text(
                        it,
                        fontSize = 11.sp,
                        color = Brand.textSecondary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }
            if (selected) {
                Icon(Icons.Filled.CheckCircle, null, tint = Brand.primary, modifier = Modifier.size(20.dp))
            }
        }
    }
}

@Composable
private fun SelectChip(label: String, selected: Boolean, onClick: () -> Unit) {
    // Pembungkus 48dp untuk area sentuh; bentuk pil tetap seperti semula.
    Box(
        modifier = Modifier
            .heightIn(min = Dimens.MinTouchTarget)
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
    Surface(
        shape = RoundedCornerShape(999.dp),
        color = if (selected) Brand.primary else Brand.card,
        border = BorderStroke(1.dp, if (selected) Brand.primary else Outline)
    ) {
        Text(
            label,
            fontSize = 12.sp,
            fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
            color = if (selected) Color.White else Brand.textPrimary,
            modifier = Modifier.padding(horizontal = 14.dp, vertical = 9.dp)
        )
    }
    }
}

@Composable
private fun DateChip(label: String, date: String, selected: Boolean, onClick: () -> Unit) {
    Box(
        modifier = Modifier
            .heightIn(min = Dimens.MinTouchTarget)
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
    Surface(
        shape = RoundedCornerShape(14.dp),
        color = if (selected) Brand.primary else Brand.card,
        border = BorderStroke(1.dp, if (selected) Brand.primary else Outline),
        modifier = Modifier.widthIn(min = 78.dp)
    ) {
        Column(
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(1.dp)
        ) {
            Text(
                label,
                fontSize = 10.sp,
                fontWeight = FontWeight.Medium,
                color = if (selected) Color.White.copy(alpha = 0.9f) else Brand.textSecondary,
                maxLines = 1
            )
            Text(
                date,
                fontSize = 12.sp,
                fontWeight = FontWeight.Bold,
                color = if (selected) Color.White else Brand.textPrimary,
                maxLines = 1
            )
        }
    }
    }
}

@Composable
private fun LoadingBlock(message: String) {
    Column(
        Modifier.fillMaxWidth().padding(top = 64.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        CircularProgressIndicator(color = Brand.primary, strokeWidth = 2.5.dp, modifier = Modifier.size(30.dp))
        Text(message, fontSize = 13.sp, color = Brand.textSecondary)
    }
}

@Composable
private fun ErrorBlock(message: String, onRetry: () -> Unit) {
    Column(
        Modifier.fillMaxWidth().padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        Icon(Icons.Filled.ErrorOutline, null, tint = Error, modifier = Modifier.size(34.dp))
        Text(message, fontSize = 13.sp, color = Brand.textSecondary, textAlign = TextAlign.Center)
        OutlinedButton(onClick = onRetry, shape = RoundedCornerShape(12.dp)) {
            Icon(Icons.Filled.Refresh, null, modifier = Modifier.size(16.dp))
            Spacer(Modifier.width(6.dp))
            Text("Coba lagi")
        }
    }
}

private fun statusColors(status: String?): Pair<Color, Color> = when (status) {
    "offered" -> PrimaryLight to Brand.primary
    "accepted", "converted_to_booking" -> SuccessSoft to Success
    "rejected", "cancelled", "expired" -> ErrorSoft to Error
    "waiting_doctor_review" -> WarningSoft to WarningText
    else -> InfoSoft to InfoStrong
}
