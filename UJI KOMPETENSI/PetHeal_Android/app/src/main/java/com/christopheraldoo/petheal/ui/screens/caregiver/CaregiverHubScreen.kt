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
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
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
 * Pusat pengasuh untuk akun yang diundang.
 *
 * Undangan tidak otomatis memberi akses. Pemilik akun melihat konsekuensi izin
 * lebih dulu, lalu memilih Terima atau Tolak.
 */
@Composable
fun CaregiverHubScreen(
    onNavigateBack: () -> Unit,
    onOpenPet: (Int) -> Unit,
    onOpenMyPets: () -> Unit = {},
    viewModel: CaregiverHubViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()
    var stopTarget by remember { mutableStateOf<PetCaregiverLink?>(null) }

    LaunchedEffect(Unit) { viewModel.load() }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Brand.page)
    ) {
        PetHealTopAppBar(
            title = "Akses Keluarga",
            onNavigateBack = onNavigateBack,
            containerColor = Brand.page
        )

        if (state.isLoading) {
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
                Surface(
                    shape = RoundedCornerShape(22.dp),
                    color = Brand.primaryDeep,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Row(
                        modifier = Modifier.padding(18.dp),
                        horizontalArrangement = Arrangement.spacedBy(14.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Box(
                            modifier = Modifier
                                .size(52.dp)
                                .clip(CircleShape)
                                .background(Color.White.copy(alpha = 0.14f)),
                            contentAlignment = Alignment.Center
                        ) {
                            Icon(
                                Icons.Filled.FamilyRestroom,
                                contentDescription = null,
                                tint = Color.White,
                                modifier = Modifier.size(26.dp)
                            )
                        }
                        Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(3.dp)) {
                            Text(
                                "Bantu merawat, tanpa mengambil alih",
                                fontSize = 16.sp,
                                fontWeight = FontWeight.Bold,
                                color = Color.White
                            )
                            Text(
                                "Akses hanya berlaku untuk hewan yang dibagikan pemiliknya.",
                                fontSize = 11.5.sp,
                                lineHeight = 16.sp,
                                color = Color.White.copy(alpha = 0.75f)
                            )
                        }
                    }
                }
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

            if (state.data.invitations.isNotEmpty()) {
                item { SectionTitle("Undangan untuk Anda", state.data.invitations.size) }
                items(state.data.invitations, key = { "invite-${it.id}" }) { link ->
                    InvitationCard(
                        link = link,
                        isBusy = state.actionId == link.id,
                        onAccept = { link.id?.let(viewModel::accept) },
                        onDecline = { link.id?.let(viewModel::decline) }
                    )
                }
            }

            if (state.data.active.isNotEmpty()) {
                item { SectionTitle("Hewan yang Anda bantu", state.data.active.size) }
                items(state.data.active, key = { "active-${it.id}" }) { link ->
                    ActiveCareCard(
                        link = link,
                        isBusy = state.actionId == link.id,
                        onOpen = { link.pet?.id?.let(onOpenPet) },
                        onStop = { stopTarget = link }
                    )
                }
            }

            if (state.data.invitations.isEmpty() && state.data.active.isEmpty()) {
                item {
                    Surface(
                        shape = RoundedCornerShape(22.dp),
                        color = Brand.card,
                        border = BorderStroke(1.dp, Outline),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Column(
                            modifier = Modifier.padding(24.dp),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Icon(
                                Icons.Filled.Pets,
                                contentDescription = null,
                                tint = Brand.primary,
                                modifier = Modifier.size(40.dp)
                            )
                            Text(
                                "Belum ada undangan",
                                fontSize = 16.sp,
                                fontWeight = FontWeight.Bold,
                                color = OnBackground
                            )
                            Text(
                                "Minta pemilik hewan mengirim undangan ke email akun PetHeal Anda. Setelah disetujui, hewan akan muncul di sini.",
                                fontSize = 12.sp,
                                lineHeight = 18.sp,
                                color = TextSecondary,
                                textAlign = TextAlign.Center
                            )
                            Spacer(Modifier.height(4.dp))
                            OutlinedButton(
                                onClick = onOpenMyPets,
                                shape = RoundedCornerShape(13.dp),
                                border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.35f)),
                                colors = ButtonDefaults.outlinedButtonColors(contentColor = Brand.primaryDeep)
                            ) {
                                Text("Atur pengasuh hewan saya", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                            }
                        }
                    }
                }
            }

            item {
                Surface(
                    shape = RoundedCornerShape(18.dp),
                    color = InfoSoft,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Row(
                        modifier = Modifier.padding(14.dp),
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        Icon(
                            Icons.Filled.Info,
                            contentDescription = null,
                            tint = InfoStrong,
                            modifier = Modifier.size(19.dp)
                        )
                        Text(
                            "Pengasuh tidak dapat melihat diagnosis, rekam medis penuh, atau data pembayaran. Pemilik dapat menghentikan akses kapan saja.",
                            fontSize = 11.sp,
                            lineHeight = 16.sp,
                            color = OnBackground.copy(alpha = 0.78f)
                        )
                    }
                }
            }
        }
        }
    }

    stopTarget?.let { link ->
        AlertDialog(
            onDismissRequest = { stopTarget = null },
            title = { Text("Hentikan akses?", fontWeight = FontWeight.Bold) },
            text = {
                Text(
                    "Anda tidak akan bisa melihat jadwal ${link.pet?.name ?: "hewan ini"} lagi. Pemilik hewan dapat mengundang Anda kembali.",
                    fontSize = 13.sp,
                    lineHeight = 19.sp
                )
            },
            confirmButton = {
                Button(
                    onClick = {
                        link.id?.let(viewModel::leave)
                        stopTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = Error)
                ) {
                    Text("Hentikan")
                }
            },
            dismissButton = {
                TextButton(onClick = { stopTarget = null }) {
                    Text("Batal", color = TextSecondary)
                }
            }
        )
    }
}

@Composable
private fun InvitationCard(
    link: PetCaregiverLink,
    isBusy: Boolean,
    onAccept: () -> Unit,
    onDecline: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(22.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.28f)),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                PetAvatar(name = link.pet?.name, photoUrl = link.pet?.photoUrl)
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(
                        link.pet?.name ?: "Hewan",
                        fontSize = 16.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        "Diundang oleh ${link.owner?.name ?: link.invitedBy?.name ?: "pemilik hewan"}",
                        fontSize = 11.sp,
                        color = TextSecondary
                    )
                }
                Surface(shape = RoundedCornerShape(50), color = Brand.primarySoft) {
                    Text(
                        "Baru",
                        fontSize = 9.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = Brand.primaryDeep,
                        modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp)
                    )
                }
            }

            PermissionPanel(link)

            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(
                    onClick = onDecline,
                    enabled = !isBusy,
                    modifier = Modifier.weight(1f).heightIn(min = 46.dp),
                    shape = RoundedCornerShape(13.dp),
                    border = BorderStroke(1.dp, Error.copy(alpha = 0.45f)),
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = Error)
                ) {
                    Text("Tolak", fontWeight = FontWeight.SemiBold)
                }
                Button(
                    onClick = onAccept,
                    enabled = !isBusy,
                    modifier = Modifier.weight(1.5f).heightIn(min = 46.dp),
                    shape = RoundedCornerShape(13.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                ) {
                    if (isBusy) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(17.dp),
                            color = Color.White,
                            strokeWidth = 2.dp
                        )
                    } else {
                        Text("Terima Undangan", fontWeight = FontWeight.Bold)
                    }
                }
            }
            Text(
                "Dengan menerima, Anda dapat melihat jadwal dan membantu check-in. Pemilik tetap pemegang keputusan medis.",
                fontSize = 10.sp,
                lineHeight = 14.sp,
                color = TextTertiary
            )
        }
    }
}

@Composable
private fun ActiveCareCard(
    link: PetCaregiverLink,
    isBusy: Boolean,
    onOpen: () -> Unit,
    onStop: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(20.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Outline),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                PetAvatar(name = link.pet?.name, photoUrl = link.pet?.photoUrl)
                Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    Text(
                        link.pet?.name ?: "Hewan",
                        fontSize = 15.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground
                    )
                    Text(
                        "Hewan milik ${link.owner?.name ?: "pemilik hewan"}",
                        fontSize = 11.sp,
                        color = TextSecondary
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

            PermissionPanel(link)

            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(
                    onClick = onStop,
                    enabled = !isBusy,
                    modifier = Modifier.weight(1f).heightIn(min = 46.dp),
                    shape = RoundedCornerShape(13.dp),
                    border = BorderStroke(1.dp, Outline),
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = TextSecondary)
                ) {
                    Text("Hentikan", fontSize = 12.sp)
                }
                Button(
                    onClick = onOpen,
                    enabled = !isBusy,
                    modifier = Modifier.weight(1.4f).heightIn(min = 46.dp),
                    shape = RoundedCornerShape(13.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Brand.primary)
                ) {
                    Text("Lihat Hewan", fontWeight = FontWeight.Bold, fontSize = 12.sp)
                }
            }
        }
    }
}

@Composable
private fun PermissionPanel(link: PetCaregiverLink) {
    val canCare = link.permission == "schedule_and_care"
    Surface(shape = RoundedCornerShape(12.dp), color = Brand.primaryWash) {
        Row(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 10.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(
                if (canCare) Icons.Filled.HealthAndSafety else Icons.Filled.Schedule,
                contentDescription = null,
                tint = Brand.primaryDeep,
                modifier = Modifier.size(16.dp)
            )
            Spacer(Modifier.width(7.dp))
            Text(
                link.permissionLabel ?: "Jadwal & check-in",
                fontSize = 11.sp,
                fontWeight = FontWeight.SemiBold,
                color = Brand.primaryDeep
            )
        }
    }
}

@Composable
private fun PetAvatar(name: String?, photoUrl: String?) {
    Box(
        modifier = Modifier
            .size(52.dp)
            .clip(CircleShape)
            .background(Brand.primarySoft),
        contentAlignment = Alignment.Center
    ) {
        if (!photoUrl.isNullOrBlank()) {
            AsyncImage(
                model = photoUrl,
                contentDescription = name,
                modifier = Modifier.fillMaxSize()
            )
        } else {
            val initial = name?.trim()?.firstOrNull()?.uppercase() ?: "H"
            Text(
                initial,
                fontSize = 18.sp,
                fontWeight = FontWeight.Bold,
                color = Brand.primaryDeep
            )
        }
    }
}

@Composable
private fun SectionTitle(title: String, count: Int) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(title, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = OnBackground)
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
