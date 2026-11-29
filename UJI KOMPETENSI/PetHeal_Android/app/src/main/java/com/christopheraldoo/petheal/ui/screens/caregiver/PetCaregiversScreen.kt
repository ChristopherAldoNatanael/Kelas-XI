package com.christopheraldoo.petheal.ui.screens.caregiver

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.FamilyRestroom
import androidx.compose.material.icons.filled.HealthAndSafety
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.MailOutline
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material.icons.filled.VerifiedUser
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.RadioButton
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import coil.compose.AsyncImage
import com.christopheraldoo.petheal.data.model.PetCaregiverLink
import com.christopheraldoo.petheal.ui.components.PetHealTopAppBar
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.ErrorSoft
import com.christopheraldoo.petheal.ui.theme.InfoSoft
import com.christopheraldoo.petheal.ui.theme.InfoStrong
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.SuccessDeep
import com.christopheraldoo.petheal.ui.theme.SuccessSoft
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware

/**
 * Pengelolaan pengasuh oleh pemilik hewan.
 *
 * Bahasa UI sengaja menghindari istilah teknis "role" atau "permission".
 * Pemilik hanya melihat dua pilihan yang menjelaskan akibatnya langsung.
 */
@Composable
fun PetCaregiversScreen(
    petId: Int,
    onNavigateBack: () -> Unit,
    viewModel: PetCaregiversViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()
    var revokeTarget by remember { mutableStateOf<PetCaregiverLink?>(null) }

    LaunchedEffect(petId) { viewModel.load(petId) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Brand.page)
            .imePadding()
    ) {
        PetHealTopAppBar(
            title = "Akses Keluarga",
            onNavigateBack = onNavigateBack,
            containerColor = Brand.page
        )

        if (state.isLoading && state.pet == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Brand.primary)
            }
        } else {
        LazyColumn(
            contentPadding = PaddingValues(20.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
            modifier = Modifier.weight(1f).navigationBarsPadding()
        ) {
            item {
                OwnerHero(
                    petName = state.pet?.name ?: "Hewan",
                    photoUrl = state.pet?.photoUrl,
                    activeCount = state.active.size,
                    pendingCount = state.pending.size
                )
            }

            item {
                NoticeCard(
                    icon = Icons.Filled.Lock,
                    title = "Rekam medis tetap privat",
                    body = "Pengasuh hanya melihat jadwal dan panduan perawatan. Diagnosis, pembayaran, dan data pribadi Anda tidak dibagikan."
                )
            }

            (state.message ?: state.error)?.let { notice ->
                item {
                    val isError = state.error != null
                    Surface(
                        shape = RoundedCornerShape(14.dp),
                        color = if (isError) ErrorSoft else SuccessSoft,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Row(
                            modifier = Modifier.padding(horizontal = 14.dp, vertical = 10.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                if (isError) Icons.Filled.Info else Icons.Filled.Check,
                                contentDescription = null,
                                tint = if (isError) Error else SuccessDeep,
                                modifier = Modifier.size(18.dp)
                            )
                            Spacer(Modifier.width(8.dp))
                            Text(
                                notice,
                                modifier = Modifier.weight(1f),
                                fontSize = 12.sp,
                                lineHeight = 17.sp,
                                color = if (isError) Error else SuccessDeep
                            )
                            TextButton(onClick = viewModel::clearNotice) {
                                Text("Tutup", fontSize = 11.sp, color = TextSecondary)
                            }
                        }
                    }
                }
            }

            item { SectionTitle("Undang pengasuh") }

            item {
                InviteCard(
                    email = state.email,
                    permission = state.permission,
                    isSubmitting = state.isSubmitting,
                    canInvite = state.canInvite,
                    onEmailChange = viewModel::setEmail,
                    onPermissionChange = viewModel::setPermission,
                    onInvite = { viewModel.invite(petId) }
                )
            }

            if (state.active.isNotEmpty()) {
                item { SectionTitle("Pengasuh aktif", state.active.size) }
                items(state.active, key = { "active-${it.id}" }) { link ->
                    CaregiverRow(
                        link = link,
                        isBusy = state.isSubmitting,
                        onPermissionChange = { permission ->
                            link.id?.let { viewModel.updatePermission(petId, it, permission) }
                        },
                        onRevoke = { revokeTarget = link }
                    )
                }
            }

            if (state.pending.isNotEmpty()) {
                item { SectionTitle("Menunggu persetujuan", state.pending.size) }
                items(state.pending, key = { "pending-${it.id}" }) { link ->
                    PendingRow(
                        link = link,
                        isBusy = state.isSubmitting,
                        onResend = { link.id?.let { viewModel.resend(petId, it) } },
                        onRevoke = { revokeTarget = link }
                    )
                }
            }

            if (state.active.isEmpty() && state.pending.isEmpty()) {
                item {
                    Surface(
                        shape = RoundedCornerShape(20.dp),
                        color = Brand.card,
                        border = BorderStroke(1.dp, Outline),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Column(
                            modifier = Modifier.padding(20.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Icon(
                                Icons.Filled.FamilyRestroom,
                                contentDescription = null,
                                tint = Brand.primary,
                                modifier = Modifier.size(36.dp)
                            )
                            Text(
                                "Belum ada pengasuh",
                                fontSize = 15.sp,
                                fontWeight = FontWeight.Bold,
                                color = OnBackground
                            )
                            Text(
                                "Undang pasangan, keluarga, atau petsitter yang sering membawa hewan ke klinik.",
                                fontSize = 12.sp,
                                lineHeight = 18.sp,
                                color = TextSecondary,
                                textAlign = TextAlign.Center
                            )
                        }
                    }
                }
            }
        }
        }
    }

    revokeTarget?.let { link ->
        AlertDialog(
            onDismissRequest = { if (!state.isSubmitting) revokeTarget = null },
            title = { Text("Cabut akses?", fontWeight = FontWeight.Bold) },
            text = {
                Text(
                    "${link.user?.name?.takeIf { it.isNotBlank() } ?: "Pengasuh"} tidak akan bisa melihat jadwal atau panduan perawatan ${state.pet?.name ?: "hewan"} lagi.",
                    fontSize = 13.sp,
                    lineHeight = 19.sp
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        link.id?.let { viewModel.revoke(petId, it) }
                        revokeTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = Error)
                ) {
                    Text("Cabut Akses")
                }
            },
            dismissButton = {
                TextButton(onClick = { revokeTarget = null }) {
                    Text("Batal", color = TextSecondary)
                }
            }
        )
    }
}

@Composable
private fun OwnerHero(
    petName: String,
    photoUrl: String?,
    activeCount: Int,
    pendingCount: Int
) {
    Surface(
        shape = RoundedCornerShape(24.dp),
        color = Brand.primaryDeep,
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(14.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Box(
                    modifier = Modifier
                        .size(54.dp)
                        .clip(CircleShape)
                        .background(Color.White.copy(alpha = 0.16f)),
                    contentAlignment = Alignment.Center
                ) {
                    if (!photoUrl.isNullOrBlank()) {
                        AsyncImage(
                            model = photoUrl,
                            contentDescription = petName,
                            modifier = Modifier.fillMaxSize()
                        )
                    } else {
                        Icon(
                            Icons.Filled.Pets,
                            contentDescription = null,
                            tint = Color.White,
                            modifier = Modifier.size(26.dp)
                        )
                    }
                }
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                    Text(
                        petName,
                        fontSize = 19.sp,
                        fontWeight = FontWeight.Bold,
                        color = Color.White,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        "Akses keluarga",
                        fontSize = 11.sp,
                        color = Color.White.copy(alpha = 0.72f)
                    )
                }
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    HeroCountChip("$activeCount aktif", filled = true)
                    if (pendingCount > 0) {
                        HeroCountChip("$pendingCount menunggu", filled = false)
                    }
                }
            }
            Text(
                "Atur siapa yang boleh membantu merawat ${petName}.",
                fontSize = 11.5.sp,
                lineHeight = 17.sp,
                color = Color.White.copy(alpha = 0.82f)
            )
        }
    }
}

@Composable
private fun HeroCountChip(label: String, filled: Boolean) {
    Surface(
        shape = RoundedCornerShape(999.dp),
        color = if (filled) Color.White.copy(alpha = 0.20f) else Color.White.copy(alpha = 0.10f)
    ) {
        Text(
            label,
            fontSize = 9.5.sp,
            fontWeight = FontWeight.Bold,
            color = Color.White,
            modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp)
        )
    }
}

@Composable
private fun InviteCard(
    email: String,
    permission: String,
    isSubmitting: Boolean,
    canInvite: Boolean,
    onEmailChange: (String) -> Unit,
    onPermissionChange: (String) -> Unit,
    onInvite: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(22.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Outline),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            OutlinedTextField(
                value = email,
                onValueChange = onEmailChange,
                modifier = Modifier.fillMaxWidth(),
                label = { Text("Email akun pengasuh") },
                placeholder = { Text("nama@email.com") },
                leadingIcon = {
                    Icon(Icons.Filled.MailOutline, contentDescription = null, tint = TextSecondary)
                },
                singleLine = true,
                shape = RoundedCornerShape(14.dp)
            )

            Row(
                horizontalArrangement = Arrangement.spacedBy(5.dp),
                verticalAlignment = Alignment.Top,
                modifier = Modifier.padding(horizontal = 2.dp)
            ) {
                Icon(
                    Icons.Filled.Info,
                    contentDescription = null,
                    tint = TextTertiary,
                    modifier = Modifier.size(13.dp)
                )
                Text(
                    "Pastikan email sudah terdaftar di aplikasi PetHeal.",
                    fontSize = 10.5.sp,
                    lineHeight = 15.sp,
                    color = TextSecondary
                )
            }

            Text(
                "Apa yang boleh dilakukan?",
                fontSize = 12.sp,
                fontWeight = FontWeight.Bold,
                color = OnBackground
            )
            PermissionOption(
                selected = permission == "schedule_only",
                title = "Jadwal & check-in",
                body = "Melihat jadwal, membawa hewan, dan mengambil nomor antrian.",
                icon = Icons.Filled.Schedule,
                onClick = { onPermissionChange("schedule_only") }
            )
            PermissionOption(
                selected = permission == "schedule_and_care",
                title = "Jadwal, check-in & panduan",
                body = "Semua di atas, ditambah daftar obat dan jadwal kontrol.",
                icon = Icons.Filled.HealthAndSafety,
                onClick = { onPermissionChange("schedule_and_care") }
            )

            Button(
                onClick = onInvite,
                enabled = canInvite,
                modifier = Modifier.fillMaxWidth().heightIn(min = 50.dp),
                shape = RoundedCornerShape(14.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = Brand.primary,
                    disabledContainerColor = Brand.primarySoft,
                    disabledContentColor = TextSecondary
                )
            ) {
                if (isSubmitting) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(18.dp),
                        color = Color.White,
                        strokeWidth = 2.dp
                    )
                } else {
                    Text("Kirim Undangan", fontWeight = FontWeight.Bold)
                }
            }
            Text(
                "Pengasuh perlu menyetujui undangan sebelum bisa melihat jadwal hewan.",
                fontSize = 11.sp,
                lineHeight = 16.sp,
                color = TextSecondary
            )
        }
    }
}

@Composable
private fun PermissionOption(
    selected: Boolean,
    title: String,
    body: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    onClick: () -> Unit
) {
    Surface(
        onClick = onClick,
        shape = RoundedCornerShape(16.dp),
        color = if (selected) Brand.primaryWash else Brand.cardAlt,
        border = BorderStroke(
            1.dp,
            if (selected) Brand.primary.copy(alpha = 0.55f) else Outline
        ),
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(12.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .size(38.dp)
                    .clip(RoundedCornerShape(12.dp))
                    .background(if (selected) Brand.primary.copy(alpha = 0.14f) else Color.White),
                contentAlignment = Alignment.Center
            ) {
                Icon(icon, contentDescription = null, tint = Brand.primaryDeep, modifier = Modifier.size(20.dp))
            }
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(title, fontSize = 12.5.sp, fontWeight = FontWeight.Bold, color = OnBackground)
                Text(body, fontSize = 10.5.sp, lineHeight = 15.sp, color = TextSecondary)
            }
            RadioButton(selected = selected, onClick = onClick)
        }
    }
}

@Composable
private fun CaregiverRow(
    link: PetCaregiverLink,
    isBusy: Boolean,
    onPermissionChange: (String) -> Unit,
    onRevoke: () -> Unit
) {
    var expanded by remember { mutableStateOf(false) }

    Surface(
        shape = RoundedCornerShape(20.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Outline),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(horizontalArrangement = Arrangement.spacedBy(11.dp), verticalAlignment = Alignment.CenterVertically) {
                Avatar(name = link.user?.name)
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(
                        link.user?.name ?: "Pengasuh",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        link.user?.email ?: "",
                        fontSize = 10.5.sp,
                        color = TextSecondary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
                Surface(shape = RoundedCornerShape(50), color = SuccessSoft) {
                    Text(
                        "Aktif",
                        fontSize = 9.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = SuccessDeep,
                        modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp)
                    )
                }
            }

            Surface(
                shape = RoundedCornerShape(12.dp),
                color = Brand.primaryWash
            ) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(horizontal = 10.dp, vertical = 8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(Icons.Filled.VerifiedUser, null, tint = Brand.primaryDeep, modifier = Modifier.size(15.dp))
                    Spacer(Modifier.width(6.dp))
                    Text(
                        link.permissionLabel ?: "Jadwal & check-in",
                        fontSize = 11.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Brand.primaryDeep,
                        modifier = Modifier.weight(1f)
                    )
                    TextButton(onClick = { expanded = !expanded }) {
                        Text(
                            if (expanded) "Tutup" else "Ubah",
                            fontSize = 10.5.sp,
                            color = Brand.primaryDeep
                        )
                    }
                }
            }

            if (expanded) {
                PermissionOption(
                    selected = link.permission == "schedule_only",
                    title = "Jadwal & check-in",
                    body = "Tanpa akses panduan perawatan.",
                    icon = Icons.Filled.Schedule,
                    onClick = { if (!isBusy) onPermissionChange("schedule_only") }
                )
                PermissionOption(
                    selected = link.permission == "schedule_and_care",
                    title = "Jadwal, check-in & panduan",
                    body = "Termasuk daftar obat dan jadwal kontrol.",
                    icon = Icons.Filled.HealthAndSafety,
                    onClick = { if (!isBusy) onPermissionChange("schedule_and_care") }
                )
            }

            Divider(color = Outline.copy(alpha = 0.6f))
            TextButton(
                onClick = onRevoke,
                enabled = !isBusy,
                modifier = Modifier.align(Alignment.End)
            ) {
                Icon(Icons.Filled.Close, null, tint = Error, modifier = Modifier.size(15.dp))
                Spacer(Modifier.width(4.dp))
                Text("Cabut akses", color = Error, fontSize = 11.sp, fontWeight = FontWeight.SemiBold)
            }
        }
    }
}

@Composable
private fun PendingRow(
    link: PetCaregiverLink,
    isBusy: Boolean,
    onResend: () -> Unit,
    onRevoke: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(18.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Outline),
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(14.dp),
            horizontalArrangement = Arrangement.spacedBy(11.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Avatar(name = link.user?.name)
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(
                    link.user?.name ?: "Pengasuh",
                    fontSize = 13.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                Text(
                    "Menunggu persetujuan · ${link.permissionLabel ?: "Jadwal"}",
                    fontSize = 10.5.sp,
                    color = TextSecondary
                )
            }
            TextButton(onClick = onResend, enabled = !isBusy) {
                Text("Kirim ulang", color = Brand.primaryDeep, fontSize = 10.5.sp, fontWeight = FontWeight.SemiBold)
            }
            TextButton(onClick = onRevoke, enabled = !isBusy) {
                Text("Batalkan", color = Error, fontSize = 10.5.sp, fontWeight = FontWeight.SemiBold)
            }
        }
    }
}

@Composable
private fun NoticeCard(
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    title: String,
    body: String
) {
    Surface(
        shape = RoundedCornerShape(18.dp),
        color = InfoSoft,
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(14.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            verticalAlignment = Alignment.Top
        ) {
            Icon(icon, contentDescription = null, tint = InfoStrong, modifier = Modifier.size(20.dp))
            Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(title, fontSize = 12.sp, fontWeight = FontWeight.Bold, color = InfoStrong)
                Text(body, fontSize = 11.sp, lineHeight = 16.sp, color = OnBackground.copy(alpha = 0.78f))
            }
        }
    }
}

@Composable
private fun Avatar(name: String?) {
    val initials = name
        ?.trim()
        ?.split(Regex("\\s+"))
        ?.filter { it.isNotBlank() }
        ?.take(2)
        ?.joinToString("") { it.first().uppercase() }
        ?.ifBlank { "P" }
        ?: "P"

    Box(
        modifier = Modifier
            .size(42.dp)
            .clip(CircleShape)
            .background(Brand.primarySoft),
        contentAlignment = Alignment.Center
    ) {
        Text(
            initials,
            fontSize = 14.sp,
            fontWeight = FontWeight.Bold,
            color = Brand.primaryDeep
        )
    }
}

@Composable
private fun SectionTitle(title: String, count: Int? = null) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(title, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = OnBackground)
        if (count != null) {
            Spacer(Modifier.width(7.dp))
            Surface(shape = CircleShape, color = Brand.primarySoft) {
                Text(
                    "$count",
                    fontSize = 10.sp,
                    fontWeight = FontWeight.Bold,
                    color = Brand.primaryDeep,
                    modifier = Modifier.padding(horizontal = 7.dp, vertical = 2.dp)
                )
            }
        }
    }
}
