package com.christopheraldoo.petheal.ui.screens.booking

import com.christopheraldoo.petheal.ui.theme.Background
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.OnPrimaryStrong
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.PrimaryDark
import com.christopheraldoo.petheal.ui.theme.PrimaryLight
import com.christopheraldoo.petheal.ui.theme.Surface
import com.christopheraldoo.petheal.ui.theme.SurfaceVariant
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.theme.TextTertiary
import com.christopheraldoo.petheal.ui.theme.WarningSoft
import com.christopheraldoo.petheal.ui.theme.WarningText

import androidx.compose.foundation.BorderStroke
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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.ChevronRight
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material.icons.filled.LocalHospital
import androidx.compose.material.icons.filled.MedicalServices
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Pets
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material.icons.outlined.SwapHoriz
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import com.christopheraldoo.petheal.data.model.Doctor
import com.christopheraldoo.petheal.data.model.Pet
import com.christopheraldoo.petheal.ui.theme.Star
import com.christopheraldoo.petheal.util.ThumbnailImage
import com.christopheraldoo.petheal.util.buildPhotoUrl
import com.christopheraldoo.petheal.util.reviewCountLabel
import com.christopheraldoo.petheal.util.speciesLabelOf
import com.christopheraldoo.petheal.ui.theme.Brand


/**
 * Langkah 1–2 alur transaksi booking.
 *
 * MULTI-CLINIC (2026-11-09): sebelumnya layar ini menampilkan dokter SEMUA
 * klinik tanpa satu pun penanda klinik, lalu diam-diam mengunci transaksi ke
 * klinik favorit di preferensi. Sekarang klinik adalah keputusan eksplisit:
 *
 *   1. pilih hewan,
 *   2. pilih KLINIK → baru dokter klinik tersebut,
 *   3. layanan/jadwal (CreateBookingScreen) tersaring ke klinik dokter.
 *
 * `initialClinicSlug` berasal dari tombol "Booking di klinik ini" pada detail
 * klinik, supaya user yang sudah memilih klinik tidak memilih ulang.
 */
@Composable
fun BookingStartScreen(
    onNavigateBack: () -> Unit,
    onNavigateToAddPet: () -> Unit = {},
    onContinue: (doctorId: Int, petId: Int) -> Unit,
    initialClinicSlug: String? = null,
    initialPetId: Int? = null,
    viewModel: BookingViewModel = hiltViewModel()
) {
    val state by viewModel.startState.collectAsStateLifecycleAware()
    val focusManager = LocalFocusManager.current

    val lifecycleOwner = LocalLifecycleOwner.current
    DisposableEffect(lifecycleOwner) {
        // Muat sekali dengan jaringan; saat layar kembali terlihat (mis. setelah
        // menambah hewan) cukup baca cache HTTP — tidak memaksa jaringan lagi.
        viewModel.loadBookingStartData(forceRefresh = true)
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) viewModel.loadBookingStartData()
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    // Hanya sejak user benar-benar memilih klinik (bukan setiap kali daftar
    // klinik dimuat ulang) — supaya tombol "Ganti" tidak dibatalkan diam-diam.
    var initialPickApplied by remember { mutableStateOf(false) }
    LaunchedEffect(state.clinics, initialClinicSlug, state.preferredClinicSlug) {
        if (initialPickApplied || state.clinics.isEmpty()) return@LaunchedEffect
        val target = state.clinics.firstOrNull {
            !initialClinicSlug.isNullOrBlank() && it.slug == initialClinicSlug
        } ?: state.clinics.firstOrNull {
            !state.preferredClinicSlug.isNullOrBlank() && it.slug == state.preferredClinicSlug
        } ?: return@LaunchedEffect
        // Menandai sudah diterapkan lebih dulu agar pemuatan ulang berikutnya
        // tidak menimpa pilihan manual user.
        initialPickApplied = true
        viewModel.selectStartClinic(target.id)
    }

    // Kontrol lanjutan datang dengan hewan yang sudah pasti: pilih sekali,
    // setelah daftar hewan tersedia, tanpa menimpa pilihan manual berikutnya.
    var initialPetApplied by remember { mutableStateOf(false) }
    LaunchedEffect(state.pets, initialPetId) {
        if (initialPetApplied || initialPetId == null) return@LaunchedEffect
        val petId = state.pets.firstOrNull { it.id == initialPetId }?.id ?: return@LaunchedEffect
        initialPetApplied = true
        viewModel.selectStartPet(petId)
    }

    val selectedDoctor = remember(state.doctors, state.selectedDoctorId) {
        state.doctors.firstOrNull { it.id == state.selectedDoctorId }
    }
    val selectedPet = remember(state.pets, state.selectedPetId) {
        state.pets.firstOrNull { it.id == state.selectedPetId }
    }
    val selectedClinic = state.selectedClinic
    val currentStep = when {
        state.selectedPetId == null -> 1
        state.selectedClinicId == null -> 2
        else -> 3
    }

    Column(modifier = Modifier.fillMaxSize().background(Brand.page)) {
        // ── Header: posisi jelas dalam alur ──
        Surface(color = Brand.card, shadowElevation = 0.dp) {
            Column {
                Row(
                    modifier = Modifier.fillMaxWidth()
                        .statusBarsPadding()
                        .padding(start = 8.dp, end = 20.dp, top = 8.dp, bottom = 4.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    IconButton(onClick = onNavigateBack) {
                        Icon(Icons.Filled.ArrowBack, contentDescription = "Kembali", tint = Brand.textPrimary)
                    }
                    Spacer(Modifier.width(4.dp))
                    Column(modifier = Modifier.weight(1f)) {
                        Text("Buat Booking", color = Brand.textPrimary, fontSize = 18.sp, fontWeight = FontWeight.Bold)
                        Text(
                            "Langkah $currentStep dari 3 · " + when (currentStep) {
                                1 -> "hewan"
                                2 -> "klinik"
                                else -> "dokter"
                            },
                            color = Brand.textSecondary, fontSize = 12.sp
                        )
                    }
                }
                BookingStartSteps(currentStep = currentStep)
                Divider(color = Brand.border, thickness = 0.5.dp)
            }
        }

        when {
            state.isLoading -> BookingStartLoading(modifier = Modifier.weight(1f))
            state.error != null && state.pets.isEmpty() && state.doctors.isEmpty() ->
                BookingStartError(
                    message = state.error ?: "Gagal memuat",
                    onRetry = viewModel::loadBookingStartData,
                    modifier = Modifier.weight(1f)
                )
            else -> LazyColumn(
                contentPadding = PaddingValues(horizontal = 16.dp, vertical = 16.dp),
                verticalArrangement = Arrangement.spacedBy(20.dp),
                modifier = Modifier.weight(1f).fillMaxWidth()
            ) {
                // ── Langkah 1: hewan ──
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        BookingStartSectionTitle(title = "Hewan siapa yang diperiksa?")
                        if (state.pets.isEmpty()) {
                            CardSurface {
                                Column(
                                    modifier = Modifier.padding(18.dp),
                                    horizontalAlignment = Alignment.CenterHorizontally,
                                    verticalArrangement = Arrangement.spacedBy(8.dp)
                                ) {
                                    Text(
                                        "Belum ada hewan terdaftar",
                                        color = Brand.textPrimary, fontSize = 14.sp, fontWeight = FontWeight.SemiBold
                                    )
                                    Text(
                                        "Daftarkan hewan dulu agar booking bisa dibuat untuknya.",
                                        color = Brand.textSecondary, fontSize = 12.sp, textAlign = TextAlign.Center
                                    )
                                    Spacer(Modifier.height(4.dp))
                                    Button(
                                        onClick = onNavigateToAddPet,
                                        shape = RoundedCornerShape(12.dp),
                                        colors = ButtonDefaults.buttonColors(
                                            containerColor = Brand.primary, contentColor = Brand.onAccent
                                        )
                                    ) {
                                        Icon(Icons.Filled.Pets, null, modifier = Modifier.size(18.dp))
                                        Spacer(Modifier.width(8.dp))
                                        Text("Tambah Hewan", fontWeight = FontWeight.SemiBold)
                                    }
                                }
                            }
                        } else {
                            LazyRow(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                                items(state.pets, key = { it.id ?: it.name.orEmpty() }) { pet ->
                                    StartPetChip(
                                        pet = pet,
                                        selected = pet.id == state.selectedPetId,
                                        onClick = { pet.id?.let(viewModel::selectStartPet) }
                                    )
                                }
                            }
                        }
                    }
                }

                // ── Langkah 2: klinik ──
                item {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        BookingStartSectionTitle(title = "Di klinik mana?")
                        Text(
                            text = when {
                                selectedClinic != null ->
                                    "Menampilkan dokter yang praktik di ${selectedClinic.name}."
                                state.clinics.isNotEmpty() ->
                                    "Satu booking hanya untuk satu klinik. Pilih klinik dulu, " +
                                        "lalu dokter yang praktik di sana."
                                else -> "Booking hanya bisa dibuat ke klinik yang punya dokter aktif."
                            },
                            color = Brand.textSecondary, fontSize = 12.sp, lineHeight = 17.sp
                        )
                        if (state.clinics.isEmpty()) {
                            CardSurface {
                                Column(
                                    modifier = Modifier.padding(20.dp).fillMaxWidth(),
                                    horizontalAlignment = Alignment.CenterHorizontally,
                                    verticalArrangement = Arrangement.spacedBy(4.dp)
                                ) {
                                    Text(
                                        "Belum ada klinik dengan dokter aktif",
                                        color = Brand.textPrimary, fontSize = 13.sp, fontWeight = FontWeight.SemiBold
                                    )
                                    Text(
                                        "Booking hanya bisa dibuat ke klinik yang punya dokter aktif.",
                                        color = Brand.textSecondary, fontSize = 12.sp, textAlign = TextAlign.Center
                                    )
                                }
                            }
                        } else if (selectedClinic == null) {
                            // Daftar klinik: dokter sengaja BELUM ditampilkan.
                            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                state.clinics.forEach { clinic ->
                                    StartClinicRow(
                                        clinic = clinic,
                                        selected = false,
                                        onClick = { viewModel.selectStartClinic(clinic.id) }
                                    )
                                }
                                if (state.totalDoctors > 0) {
                                    Text(
                                        "${state.totalDoctors} dokter aktif di ${state.clinics.size} klinik",
                                        color = Brand.textTertiary, fontSize = 11.sp,
                                        modifier = Modifier.padding(top = 2.dp)
                                    )
                                }
                            }
                        } else {
                            StartSelectedClinicCard(
                                name = selectedClinic.name,
                                address = selectedClinic.address,
                                doctorCount = selectedClinic.doctorCount,
                                onChangeClinic = viewModel::clearStartClinic
                            )
                        }
                    }
                }

                // ── Langkah 3 (bagian dokter): hanya dokter klinik terpilih ──
                if (selectedClinic != null) {
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            BookingStartSectionTitle(title = "Dokter mana yang menangani?")
                            OutlinedTextField(
                                value = state.searchQuery,
                                onValueChange = viewModel::onStartSearch,
                                placeholder = {
                                    Text(
                                        "Cari nama atau spesialisasi di klinik ini",
                                        color = Brand.textSecondary, fontSize = 13.sp
                                    )
                                },
                                leadingIcon = {
                                    Icon(
                                        Icons.Outlined.Search, null,
                                        tint = Brand.textSecondary, modifier = Modifier.size(20.dp)
                                    )
                                },
                                singleLine = true,
                                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
                                keyboardActions = KeyboardActions(onSearch = { focusManager.clearFocus() }),
                                shape = RoundedCornerShape(14.dp),
                                colors = OutlinedTextFieldDefaults.colors(
                                    focusedTextColor = Brand.textPrimary, unfocusedTextColor = Brand.textPrimary,
                                    focusedBorderColor = Brand.primary, unfocusedBorderColor = Brand.border,
                                    cursorColor = Brand.primary,
                                    focusedContainerColor = Brand.card, unfocusedContainerColor = Brand.card
                                ),
                                modifier = Modifier.fillMaxWidth()
                            )
                            if (state.filteredDoctors.isEmpty()) {
                                CardSurface {
                                    Text(
                                        if (state.searchQuery.isNotBlank())
                                            "Tidak ada dokter di klinik ini yang cocok dengan pencarian."
                                        else
                                            "Klinik ini belum punya dokter aktif. Pilih klinik lain.",
                                        color = Brand.textSecondary, fontSize = 13.sp,
                                        textAlign = TextAlign.Center,
                                        modifier = Modifier.padding(20.dp).fillMaxWidth()
                                    )
                                }
                            }
                        }
                    }
                    items(state.filteredDoctors, key = { it.id ?: 0 }) { doctor ->
                        StartDoctorRow(
                            doctor = doctor,
                            selected = doctor.id == state.selectedDoctorId,
                            onClick = { doctor.id?.let(viewModel::selectStartDoctor) }
                        )
                    }
                }

                state.error?.let { message ->
                    item {
                        CardSurface(color = WarningSoft, borderColor = null) {
                            Text(
                                message,
                                color = WarningText, fontSize = 12.sp,
                                modifier = Modifier.padding(12.dp)
                            )
                        }
                    }
                }
                item { Spacer(Modifier.height(84.dp)) }
            }
        }

        // ── Bottom bar: ringkasan + satu CTA ──
        Surface(color = Brand.card, shadowElevation = 0.dp, modifier = Modifier.navigationBarsPadding()) {
            Column {
                Divider(color = Brand.border, thickness = 0.5.dp)
                Column(modifier = Modifier.padding(horizontal = 16.dp, vertical = 14.dp)) {
                    Text(
                        text = when {
                            selectedPet == null -> "Pilih hewan dulu untuk lanjut"
                            selectedClinic == null -> "Pilih klinik tujuan booking"
                            selectedDoctor == null ->
                                "${selectedPet.name ?: "Hewan"} di ${selectedClinic.name} — pilih dokter"
                            else -> "${selectedPet.name} · ${selectedDoctor.name} · ${selectedClinic.name}"
                        },
                        color = Brand.textSecondary, fontSize = 12.sp,
                        maxLines = 2, overflow = TextOverflow.Ellipsis
                    )
                    Spacer(Modifier.height(8.dp))
                    Button(
                        onClick = {
                            val d = state.selectedDoctorId
                            val p = state.selectedPetId
                            if (d != null && p != null) onContinue(d, p)
                        },
                        enabled = state.canContinue,
                        shape = RoundedCornerShape(14.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = Brand.primary, contentColor = Brand.onAccent,
                            disabledContainerColor = Brand.border, disabledContentColor = Brand.textSecondary
                        ),
                        modifier = Modifier.fillMaxWidth().height(52.dp)
                    ) {
                        Icon(Icons.Outlined.CalendarMonth, null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(8.dp))
                        Text("Lanjut ke layanan & jadwal", fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
                    }
                }
            }
        }
    }
}

// ── Building blocks ─────────────────────────────────────────────────────────

@Composable
private fun CardSurface(
    color: Color = Brand.card,
    borderColor: Color? = Brand.border,
    content: @Composable () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = color,
        border = borderColor?.let { BorderStroke(1.dp, it) },
        modifier = Modifier.fillMaxWidth()
    ) {
        content()
    }
}

@Composable
private fun BookingStartSteps(currentStep: Int) {
    Row(
        modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp)
    ) {
        BookingStartStepPill(
            number = "1", label = "Hewan",
            active = currentStep >= 1, done = currentStep > 1
        )
        Box(modifier = Modifier.weight(1f).height(1.dp).background(Brand.border))
        BookingStartStepPill(
            number = "2", label = "Klinik",
            active = currentStep >= 2, done = currentStep > 2
        )
        Box(modifier = Modifier.weight(1f).height(1.dp).background(Brand.border))
        BookingStartStepPill(
            number = "3", label = "Dokter",
            active = currentStep >= 3, done = false
        )
    }
}

@Composable
private fun BookingStartStepPill(number: String, label: String, active: Boolean, done: Boolean) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp)
    ) {
        Box(
            modifier = Modifier.size(22.dp).clip(CircleShape)
                .background(if (done) Brand.primaryDeep else if (active) Brand.primary else Brand.border),
            contentAlignment = Alignment.Center
        ) {
            if (done) {
                Icon(Icons.Filled.CheckCircle, null, tint = Brand.onAccent, modifier = Modifier.size(14.dp))
            } else {
                Text(
                    number,
                    color = if (active) Brand.onAccent else Brand.textSecondary,
                    fontSize = 11.sp, fontWeight = FontWeight.Bold
                )
            }
        }
        Text(
            label,
            color = if (active) Brand.textPrimary else Brand.textSecondary,
            fontSize = 12.sp, fontWeight = if (active) FontWeight.SemiBold else FontWeight.Normal
        )
    }
}

@Composable
private fun BookingStartSectionTitle(title: String) {
    // Nomor langkah hanya tampil sekali di header; badge angka di tiap judul
    // membuat halaman terasa mengulang langkah yang sama (audit UI).
    Text(title, color = Brand.textPrimary, fontSize = 16.sp, fontWeight = FontWeight.Bold)
}

/** Satu baris klinik yang bisa dipilih, lengkap dengan jumlah dokter aktif. */
@Composable
private fun StartClinicRow(
    clinic: BookingClinicOption,
    selected: Boolean,
    onClick: () -> Unit
) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(if (selected) Brand.primarySoft else Brand.card)
            .border(1.dp, if (selected) Brand.primary else Brand.border, RoundedCornerShape(16.dp))
            .clickable(onClick = onClick)
            .padding(12.dp)
    ) {
        Box(
            modifier = Modifier.size(40.dp).clip(RoundedCornerShape(12.dp))
                .background(Brand.primary.copy(alpha = 0.12f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(Icons.Filled.LocalHospital, null, tint = Brand.primaryDeep, modifier = Modifier.size(20.dp))
        }
        Spacer(Modifier.width(12.dp))
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(1.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    clinic.name,
                    color = Brand.textPrimary, fontSize = 14.sp, fontWeight = FontWeight.SemiBold,
                    maxLines = 1, overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f, fill = false)
                )
                if (clinic.isPreferred) {
                    Spacer(Modifier.width(6.dp))
                    PreferredTag()
                }
            }
            if (!clinic.address.isNullOrBlank()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(
                        Icons.Filled.LocationOn, null,
                        tint = Brand.textTertiary, modifier = Modifier.size(12.dp)
                    )
                    Spacer(Modifier.width(3.dp))
                    Text(
                        clinic.address.orEmpty(),
                        color = Brand.textSecondary, fontSize = 11.sp,
                        maxLines = 1, overflow = TextOverflow.Ellipsis
                    )
                }
            }
            Text(
                "${clinic.doctorCount} dokter aktif",
                color = Brand.textTertiary, fontSize = 11.sp
            )
        }
        Spacer(Modifier.width(8.dp))
        Icon(Icons.Filled.ChevronRight, null, tint = Brand.textSecondary, modifier = Modifier.size(20.dp))
    }
}

/** Klinik terpilih: satu kartu tegas + jalan keluar yang jelas untuk ganti. */
@Composable
private fun StartSelectedClinicCard(
    name: String,
    address: String?,
    doctorCount: Int,
    onChangeClinic: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = Brand.primarySoft,
        border = BorderStroke(1.dp, Brand.primary.copy(alpha = 0.45f)),
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(start = 12.dp, top = 12.dp, bottom = 12.dp, end = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier.size(40.dp).clip(RoundedCornerShape(12.dp))
                    .background(Brand.primary.copy(alpha = 0.18f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(Icons.Filled.LocalHospital, null, tint = Brand.primaryDeep, modifier = Modifier.size(20.dp))
            }
            Spacer(Modifier.width(12.dp))
            Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(1.dp)) {
                Text(
                    "Booking di klinik ini",
                    color = Brand.primaryDeep, fontSize = 10.5.sp, fontWeight = FontWeight.SemiBold
                )
                Text(
                    name,
                    color = Brand.textPrimary, fontSize = 14.sp, fontWeight = FontWeight.Bold,
                    maxLines = 1, overflow = TextOverflow.Ellipsis
                )
                if (!address.isNullOrBlank()) {
                    Text(
                        address,
                        color = Brand.textSecondary, fontSize = 11.sp,
                        maxLines = 1, overflow = TextOverflow.Ellipsis
                    )
                } else {
                    Text("$doctorCount dokter aktif", color = Brand.textSecondary, fontSize = 11.sp)
                }
            }
            TextButton(onClick = onChangeClinic, contentPadding = PaddingValues(horizontal = 8.dp)) {
                Icon(Icons.Outlined.SwapHoriz, null, tint = Brand.primaryDeep, modifier = Modifier.size(16.dp))
                Spacer(Modifier.width(4.dp))
                Text("Ganti", color = Brand.primaryDeep, fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
            }
        }
    }
}

@Composable
private fun PreferredTag() {
    Surface(shape = RoundedCornerShape(6.dp), color = Brand.cardAlt) {
        Text(
            "Terakhir dipakai",
            color = Brand.textSecondary, fontSize = 9.5.sp, fontWeight = FontWeight.SemiBold,
            modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp)
        )
    }
}

@Composable
private fun StartPetChip(pet: Pet, selected: Boolean, onClick: () -> Unit) {
    Surface(
        shape = CircleShape,
        color = if (selected) Brand.primary else Brand.card,
        border = if (selected) null else BorderStroke(1.dp, Brand.border),
        modifier = Modifier.clip(CircleShape).clickable(onClick = onClick)
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 10.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Box(
                modifier = Modifier.size(32.dp).clip(CircleShape)
                    .background(if (selected) Brand.onAccent.copy(alpha = 0.15f) else Brand.page),
                contentAlignment = Alignment.Center
            ) {
                val photo = remember(pet.photo) { buildPhotoUrl(pet.photo) }
                if (!photo.isNullOrBlank()) {
                    ThumbnailImage(
                        model = photo,
                        contentDescription = pet.name,
                        modifier = Modifier.fillMaxSize().clip(CircleShape)
                    )
                } else {
                    Icon(
                        Icons.Filled.Pets, null,
                        tint = if (selected) Brand.onAccent else Brand.textSecondary,
                        modifier = Modifier.size(18.dp)
                    )
                }
            }
            Column {
                Text(
                    pet.name ?: "—",
                    fontSize = 13.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = if (selected) Brand.onAccent else Brand.textPrimary
                )
                Text(
                    speciesLabelOf(pet.species),
                    fontSize = 11.sp,
                    color = if (selected) Brand.onAccent.copy(alpha = 0.8f) else Brand.textSecondary
                )
            }
            if (selected) {
                Icon(Icons.Filled.CheckCircle, null, tint = Brand.onAccent, modifier = Modifier.size(18.dp))
            }
        }
    }
}

@Composable
private fun StartDoctorRow(doctor: Doctor, selected: Boolean, onClick: () -> Unit) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(if (selected) Brand.primary.copy(alpha = 0.08f) else Brand.card)
            .border(
                1.dp,
                if (selected) Brand.primary else Brand.border,
                RoundedCornerShape(16.dp)
            )
            .clickable(onClick = onClick)
            .padding(12.dp)
    ) {
        Box(
            modifier = Modifier.size(48.dp).clip(CircleShape).background(Brand.page),
            contentAlignment = Alignment.Center
        ) {
            val photo = remember(doctor.photo) { buildPhotoUrl(doctor.photo) }
            if (!photo.isNullOrBlank()) {
                ThumbnailImage(
                    model = photo,
                    contentDescription = doctor.name,
                    modifier = Modifier.fillMaxSize().clip(CircleShape)
                )
            } else {
                Icon(Icons.Filled.Person, null, tint = Brand.textSecondary, modifier = Modifier.size(24.dp))
            }
        }
        Spacer(Modifier.width(12.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(
                doctor.name ?: "Tidak diketahui",
                color = Brand.textPrimary, fontSize = 14.sp, fontWeight = FontWeight.SemiBold,
                maxLines = 1, overflow = TextOverflow.Ellipsis
            )
            Text(
                doctor.specialization ?: "Dokter Hewan",
                color = Brand.primary, fontSize = 12.sp, fontWeight = FontWeight.Medium,
                maxLines = 1, overflow = TextOverflow.Ellipsis
            )
            Spacer(Modifier.height(2.dp))
            val avg = doctor.averageRating
            val startReviewTotal = doctor.reviewsCount ?: 0
            if (avg != null && avg > 0) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Filled.Star, null, tint = Star, modifier = Modifier.size(12.dp))
                    Spacer(Modifier.width(4.dp))
                    Text(
                        "%.1f".format(avg),
                        color = Brand.textPrimary, fontSize = 11.sp, fontWeight = FontWeight.Bold
                    )
                    if (startReviewTotal > 0) {
                        Text(
                            " · ${reviewCountLabel(startReviewTotal)}",
                            color = Brand.textSecondary, fontSize = 11.sp
                        )
                    }
                }
            } else {
                Text("Belum ada ulasan", color = Brand.textSecondary, fontSize = 11.sp)
            }
        }
        Spacer(Modifier.width(8.dp))
        if (selected) {
            Icon(Icons.Filled.CheckCircle, null, tint = Brand.primary, modifier = Modifier.size(22.dp))
        } else {
            Icon(Icons.Filled.ChevronRight, null, tint = Brand.textSecondary, modifier = Modifier.size(20.dp))
        }
    }
}

@Composable
private fun BookingStartLoading(modifier: Modifier = Modifier) {
    Box(modifier = modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
        Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
            CircularProgressIndicator(color = Brand.primary)
            Text("Menyiapkan pilihan booking...", color = Brand.textSecondary, fontSize = 13.sp)
        }
    }
}

@Composable
private fun BookingStartError(message: String, onRetry: () -> Unit, modifier: Modifier = Modifier) {
    Box(modifier = modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(8.dp),
            modifier = Modifier.padding(32.dp)
        ) {
            Icon(Icons.Filled.MedicalServices, null, tint = Brand.textSecondary, modifier = Modifier.size(48.dp))
            Text("Tidak bisa memuat pilihan", color = Brand.textPrimary, fontSize = 16.sp, fontWeight = FontWeight.SemiBold)
            Text(message, color = Brand.textSecondary, fontSize = 13.sp, textAlign = TextAlign.Center)
            Spacer(Modifier.height(8.dp))
            OutlinedButton(
                onClick = onRetry,
                shape = RoundedCornerShape(50),
                border = BorderStroke(1.dp, Brand.primary)
            ) {
                Icon(Icons.Filled.Refresh, null, tint = Brand.primary, modifier = Modifier.size(16.dp))
                Spacer(Modifier.width(6.dp))
                Text("Coba Lagi", color = Brand.primary, fontWeight = FontWeight.SemiBold)
            }
        }
    }
}
