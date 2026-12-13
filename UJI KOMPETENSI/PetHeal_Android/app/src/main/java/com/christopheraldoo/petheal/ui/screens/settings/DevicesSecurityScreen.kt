package com.christopheraldoo.petheal.ui.screens.settings

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.DevicesOther
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Laptop
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Logout
import androidx.compose.material.icons.outlined.MoreVert
import androidx.compose.material.icons.outlined.PhoneAndroid
import androidx.compose.material.icons.outlined.Refresh
import androidx.compose.material.icons.outlined.Shield
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material.icons.rounded.ArrowBack
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CenterAlignedTopAppBar
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Divider
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBarDefaults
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
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.data.model.AuthDeviceDto
import com.christopheraldoo.petheal.data.model.SecurityEventDto
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.components.ErrorState
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.util.formatRelativeTime

/**
 * Perangkat & Keamanan.
 *
 * Tujuan layar:
 * 1. Menjawab "akun saya sedang masuk di mana saja?" dengan daftar nyata dari
 *    server (bukan perkiraan klien).
 * 2. Memberi satu tindakan tegas untuk keadaan darurat: keluarkan semua
 *    perangkat lain, tanpa mengeluarkan perangkat yang sedang dipakai.
 * 3. Menampilkan aktivitas mencurigakan yang dideteksi server (perangkat baru,
 *    banyak IP, percobaan masuk gagal berulang).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DevicesSecurityScreen(
    onNavigateBack: () -> Unit,
    viewModel: DevicesSecurityViewModel = hiltViewModel()
) {
    val state by viewModel.uiState.collectAsStateLifecycleAware()

    val snackbarHostState = remember { SnackbarHostState() }
    var revokeTarget by remember { mutableStateOf<AuthDeviceDto?>(null) }
    var showRevokeAllDialog by remember { mutableStateOf(false) }
    var renameText by remember { mutableStateOf("") }

    // Pesan sukses sekali pakai → snackbar, lalu dibersihkan.
    LaunchedEffect(state.notice) {
        state.notice?.let {
            snackbarHostState.showSnackbar(it)
            viewModel.consumeNotice()
        }
    }

    // Error saat memuat pertama ditampilkan sebagai ErrorState (bukan snackbar)
    // supaya pengguna punya tombol "Coba lagi". Error aksi (cabut/ganti nama)
    // tetap lewat snackbar karena daftar sudah tampil.
    LaunchedEffect(state.error, state.devices.isEmpty()) {
        state.error?.let {
            if (state.devices.isNotEmpty()) {
                snackbarHostState.showSnackbar(it)
                viewModel.consumeError()
            }
        }
    }

    // Dialog ganti nama terbuka dari state agar tetap konsisten saat rotasi.
    val renameTarget = state.renameTarget
    LaunchedEffect(renameTarget?.id) {
        renameTarget?.let { renameText = it.name }
    }

    Scaffold(
        containerColor = Brand.page,
        snackbarHost = { SnackbarHost(snackbarHostState) },
        topBar = {
            CenterAlignedTopAppBar(
                title = {
                    Text(
                        text = stringResource(R.string.devices_title),
                        fontSize = 17.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Brand.textPrimary
                    )
                },
                navigationIcon = {
                    IconButton(onClick = onNavigateBack) {
                        Icon(
                            imageVector = Icons.Rounded.ArrowBack,
                            contentDescription = stringResource(R.string.devices_back),
                            tint = Brand.textPrimary
                        )
                    }
                },
                actions = {
                    if (state.isRefreshing) {
                        CircularProgressIndicator(
                            modifier = Modifier
                                .padding(end = 16.dp)
                                .size(18.dp),
                            strokeWidth = 2.dp,
                            color = Brand.primary
                        )
                    } else {
                        IconButton(onClick = { viewModel.load(showSpinner = false) }) {
                            Icon(
                                imageVector = Icons.Outlined.Refresh,
                                contentDescription = stringResource(R.string.devices_refresh),
                                tint = Brand.textPrimary
                            )
                        }
                    }
                },
                colors = TopAppBarDefaults.centerAlignedTopAppBarColors(containerColor = Brand.page)
            )
        }
    ) { padding ->
        when {
            state.isLoading -> LoadingState(Modifier.padding(padding))

            state.error != null && state.devices.isEmpty() -> {
                ErrorState(
                    title = stringResource(R.string.devices_title),
                    message = stringResource(R.string.devices_error_load),
                    primaryActionText = stringResource(R.string.common_retry),
                    onPrimaryActionClick = { viewModel.load() },
                    modifier = Modifier
                        .fillMaxSize()
                        .padding(padding)
                )
            }

            else -> Content(
                state = state,
                modifier = Modifier.padding(padding),
                onRequestRevoke = { revokeTarget = it },
                onRequestRename = viewModel::requestRename,
                onRevokeAll = { showRevokeAllDialog = true },
                onMarkRead = viewModel::markEventsRead
            )
        }
    }

    // ── Dialog: keluarkan satu perangkat ────────────────────────────────────
    revokeTarget?.let { device ->
        AlertDialog(
            onDismissRequest = { revokeTarget = null },
            title = { Text(stringResource(R.string.devices_revoke_confirm_title), fontWeight = FontWeight.SemiBold) },
            text = { Text(stringResource(R.string.devices_revoke_confirm_body, device.name)) },
            confirmButton = {
                TextButton(
                    onClick = {
                        revokeTarget = null
                        viewModel.revokeDevice(device)
                    }
                ) { Text(stringResource(R.string.devices_action_revoke), color = Brand.rose) }
            },
            dismissButton = {
                TextButton(onClick = { revokeTarget = null }) {
                    Text(stringResource(R.string.common_cancel))
                }
            }
        )
    }

    // ── Dialog: keluarkan semua perangkat lain ──────────────────────────────
    if (showRevokeAllDialog) {
        AlertDialog(
            onDismissRequest = { showRevokeAllDialog = false },
            title = { Text(stringResource(R.string.devices_revoke_all_confirm_title), fontWeight = FontWeight.SemiBold) },
            text = { Text(stringResource(R.string.devices_revoke_all_confirm_body)) },
            confirmButton = {
                TextButton(
                    enabled = !state.isRevokingAll,
                    onClick = {
                        showRevokeAllDialog = false
                        viewModel.revokeAllOtherDevices()
                    }
                ) { Text(stringResource(R.string.devices_action_revoke), color = Brand.rose) }
            },
            dismissButton = {
                TextButton(onClick = { showRevokeAllDialog = false }) {
                    Text(stringResource(R.string.common_cancel))
                }
            }
        )
    }

    // ── Dialog: ganti nama perangkat ────────────────────────────────────────
    if (renameTarget != null) {
        AlertDialog(
            onDismissRequest = viewModel::dismissRename,
            title = { Text(stringResource(R.string.devices_rename_title), fontWeight = FontWeight.SemiBold) },
            text = {
                OutlinedTextField(
                    value = renameText,
                    onValueChange = { if (it.length <= 60) renameText = it },
                    singleLine = true,
                    label = { Text(stringResource(R.string.devices_rename_title)) },
                    placeholder = { Text(stringResource(R.string.devices_rename_hint)) },
                    keyboardOptions = KeyboardOptions(imeAction = ImeAction.Done),
                    keyboardActions = KeyboardActions(onDone = { viewModel.renameDevice(renameText) })
                )
            },
            confirmButton = {
                TextButton(
                    enabled = renameText.trim().length >= 2 && state.busyDeviceId == null,
                    onClick = { viewModel.renameDevice(renameText) }
                ) { Text(stringResource(R.string.devices_rename_save)) }
            },
            dismissButton = {
                TextButton(onClick = viewModel::dismissRename) {
                    Text(stringResource(R.string.common_cancel))
                }
            }
        )
    }
}

// ────────────────────────────────────────────────────────────────────────────
// Konten
// ────────────────────────────────────────────────────────────────────────────

@Composable
private fun Content(
    state: DevicesSecurityViewModel.UiState,
    modifier: Modifier = Modifier,
    onRequestRevoke: (AuthDeviceDto) -> Unit,
    onRequestRename: (AuthDeviceDto) -> Unit,
    onRevokeAll: () -> Unit,
    onMarkRead: () -> Unit
) {
    val others = state.otherDevices

    LazyColumn(
        modifier = modifier.fillMaxSize(),
        contentPadding = androidx.compose.foundation.layout.PaddingValues(
            start = 20.dp,
            end = 20.dp,
            top = 4.dp,
            bottom = 32.dp
        ),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        item { SummaryCard(state) }

        item {
            SectionLabel(stringResource(R.string.devices_section_current), topPadding = 12.dp)
        }

        item {
            state.currentDevice?.let { device ->
                DeviceCard(
                    device = device,
                    isCurrent = true,
                    busy = state.busyDeviceId == device.id,
                    onRename = { onRequestRename(device) },
                    onRevoke = null
                )
            }
        }

        item {
            SectionLabel(stringResource(R.string.devices_section_others), topPadding = 8.dp)
        }

        if (others.isEmpty()) {
            item { EmptyCard(stringResource(R.string.devices_empty_others)) }
        } else {
            items(items = others, key = { it.id }) { device ->
                DeviceCard(
                    device = device,
                    isCurrent = false,
                    busy = state.busyDeviceId == device.id,
                    onRename = { onRequestRename(device) },
                    onRevoke = { onRequestRevoke(device) }
                )
            }

            item {
                Column(modifier = Modifier.padding(top = 4.dp)) {
                    OutlinedButton(
                        onClick = onRevokeAll,
                        enabled = !state.isRevokingAll,
                        modifier = Modifier
                            .fillMaxWidth()
                            .heightIn(min = Dimens.MinTouchTarget),
                        shape = RoundedCornerShape(14.dp),
                        border = BorderStroke(1.dp, Brand.rose.copy(alpha = 0.45f))
                    ) {
                        if (state.isRevokingAll) {
                            CircularProgressIndicator(
                                modifier = Modifier.size(16.dp),
                                strokeWidth = 2.dp,
                                color = Brand.rose
                            )
                            Spacer(Modifier.width(10.dp))
                        } else {
                            Icon(
                                imageVector = Icons.Outlined.Logout,
                                contentDescription = null,
                                tint = Brand.rose,
                                modifier = Modifier.size(18.dp)
                            )
                            Spacer(Modifier.width(10.dp))
                        }
                        Text(
                            text = stringResource(R.string.devices_revoke_all),
                            color = Brand.rose,
                            fontSize = 14.sp,
                            fontWeight = FontWeight.SemiBold
                        )
                    }
                    Text(
                        text = stringResource(R.string.devices_revoke_all_hint),
                        color = Brand.textTertiary,
                        fontSize = 12.sp,
                        modifier = Modifier.padding(start = 4.dp, top = 6.dp)
                    )
                }
            }
        }

        item {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(top = 16.dp, bottom = 4.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                SectionLabel(
                    text = stringResource(R.string.devices_section_events),
                    modifier = Modifier.weight(1f)
                )
                if (state.unreadEvents > 0) {
                    UnreadPill(count = state.unreadEvents)
                }
            }
        }

        if (state.events.isEmpty()) {
            item { EmptyCard(stringResource(R.string.devices_empty_events)) }
        } else {
            item {
                Surface(
                    shape = RoundedCornerShape(18.dp),
                    color = Brand.card,
                    border = BorderStroke(1.dp, Brand.border)
                ) {
                    Column {
                        state.events.forEachIndexed { index, event ->
                            SecurityEventRow(event = event)
                            if (index != state.events.lastIndex) {
                                Divider(
                                    color = Brand.border,
                                    thickness = 1.dp,
                                    modifier = Modifier.padding(start = 60.dp)
                                )
                            }
                        }
                    }
                }
            }

            if (state.unreadEvents > 0) {
                item {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.End
                    ) {
                        TextButton(
                            onClick = onMarkRead,
                            enabled = !state.isMarkingRead,
                            modifier = Modifier.heightIn(min = Dimens.MinTouchTarget)
                        ) {
                            Text(
                                stringResource(R.string.devices_events_mark_read),
                                fontSize = 13.sp,
                                fontWeight = FontWeight.SemiBold
                            )
                        }
                    }
                }
            } else {
                item {
                    Text(
                        text = stringResource(R.string.devices_events_read_all),
                        color = Brand.textTertiary,
                        fontSize = 12.sp,
                        modifier = Modifier.padding(start = 4.dp, top = 2.dp)
                    )
                }
            }
        }

        item {
            NoteCard()
        }
    }
}

// ────────────────────────────────────────────────────────────────────────────
// Bagian-bagian layar
// ────────────────────────────────────────────────────────────────────────────

@Composable
private fun SummaryCard(state: DevicesSecurityViewModel.UiState) {
    val needsAttention = state.needsAttention
    val container = if (needsAttention) Brand.amberSoft else Brand.primarySoft
    val accent = if (needsAttention) Brand.amberDeep else Brand.primaryDeep

    Surface(
        shape = RoundedCornerShape(20.dp),
        color = container,
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 8.dp)
    ) {
        Row(
            modifier = Modifier.padding(horizontal = 18.dp, vertical = 18.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .size(46.dp)
                    .clip(CircleShape)
                    .background(Color.White.copy(alpha = 0.65f)),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = if (needsAttention) Icons.Outlined.WarningAmber else Icons.Outlined.Shield,
                    contentDescription = null,
                    tint = accent,
                    modifier = Modifier.size(24.dp)
                )
            }

            Spacer(Modifier.width(14.dp))

            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = stringResource(
                        if (needsAttention) R.string.devices_status_warning else R.string.devices_status_safe
                    ),
                    color = Brand.textPrimary,
                    fontSize = 16.sp,
                    fontWeight = FontWeight.SemiBold
                )
                Spacer(Modifier.height(2.dp))
                Text(
                    text = if (state.unreadEvents > 0) {
                        stringResource(
                            R.string.devices_status_detail,
                            state.devices.size,
                            state.unreadEvents
                        )
                    } else {
                        stringResource(
                            R.string.devices_status_detail_no_events,
                            state.devices.size
                        )
                    },
                    color = Brand.textSecondary,
                    fontSize = 12.5.sp,
                    lineHeight = 17.sp
                )
            }
        }
    }
}

@Composable
private fun SectionLabel(
    text: String,
    topPadding: Dp = 0.dp,
    modifier: Modifier = Modifier
) {
    Text(
        text = text.uppercase(),
        color = Brand.textTertiary,
        fontSize = 11.sp,
        fontWeight = FontWeight.Bold,
        letterSpacing = 0.6.sp,
        modifier = modifier.padding(start = 4.dp, top = topPadding, bottom = 2.dp)
    )
}

@Composable
private fun DeviceCard(
    device: AuthDeviceDto,
    isCurrent: Boolean,
    busy: Boolean,
    onRename: () -> Unit,
    onRevoke: (() -> Unit)?
) {
    var menuOpen by remember { mutableStateOf(false) }

    Surface(
        shape = RoundedCornerShape(18.dp),
        color = Brand.card,
        border = BorderStroke(
            width = if (isCurrent) 1.5.dp else 1.dp,
            color = if (isCurrent) Brand.primary.copy(alpha = 0.35f) else Brand.border
        ),
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier.padding(start = 14.dp, end = 6.dp, top = 14.dp, bottom = 14.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .size(42.dp)
                    .clip(RoundedCornerShape(12.dp))
                    .background(if (isCurrent) Brand.primarySoft else Brand.cardAlt),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = platformIcon(device.platform),
                    contentDescription = null,
                    tint = if (isCurrent) Brand.primaryDeep else Brand.textSecondary,
                    modifier = Modifier.size(21.dp)
                )
            }

            Spacer(Modifier.width(12.dp))

            Column(modifier = Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = device.name,
                        color = Brand.textPrimary,
                        fontSize = 14.5.sp,
                        fontWeight = FontWeight.SemiBold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f, fill = false)
                    )
                    if (isCurrent) {
                        Spacer(Modifier.width(8.dp))
                        CurrentBadge()
                    }
                }
                Spacer(Modifier.height(3.dp))
                Text(
                    text = metaLine(device),
                    color = Brand.textSecondary,
                    fontSize = 12.5.sp,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }

            if (busy) {
                CircularProgressIndicator(
                    modifier = Modifier
                        .padding(end = 10.dp)
                        .size(18.dp),
                    strokeWidth = 2.dp,
                    color = Brand.primary
                )
            } else {
                Box {
                    IconButton(onClick = { menuOpen = true }) {
                        Icon(
                            imageVector = Icons.Outlined.MoreVert,
                            contentDescription = stringResource(R.string.devices_action_more),
                            tint = Brand.textSecondary
                        )
                    }

                    DropdownMenu(
                        expanded = menuOpen,
                        onDismissRequest = { menuOpen = false }
                    ) {
                        DropdownMenuItem(
                            text = { Text(stringResource(R.string.devices_action_rename)) },
                            onClick = {
                                menuOpen = false
                                onRename()
                            }
                        )
                        if (onRevoke != null) {
                            DropdownMenuItem(
                                text = {
                                    Text(
                                        stringResource(R.string.devices_action_revoke),
                                        color = Brand.rose
                                    )
                                },
                                onClick = {
                                    menuOpen = false
                                    onRevoke()
                                }
                            )
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun CurrentBadge() {
    Surface(
        shape = RoundedCornerShape(50),
        color = Brand.primarySoft
    ) {
        Text(
            text = stringResource(R.string.devices_badge_current),
            color = Brand.primaryDeep,
            fontSize = 10.5.sp,
            fontWeight = FontWeight.Bold,
            modifier = Modifier.padding(horizontal = 8.dp, vertical = 3.dp)
        )
    }
}

@Composable
private fun UnreadPill(count: Int) {
    Surface(shape = RoundedCornerShape(50), color = Brand.skySoft) {
        Text(
            text = stringResource(R.string.devices_events_unread, count),
            color = Brand.skyDeep,
            fontSize = 11.sp,
            fontWeight = FontWeight.Bold,
            modifier = Modifier.padding(horizontal = 9.dp, vertical = 4.dp)
        )
    }
}

@Composable
private fun SecurityEventRow(event: SecurityEventDto) {
    val (container, tint) = when (event.severity) {
        "critical" -> Brand.roseSoft to Brand.rose
        "warning" -> Brand.amberSoft to Brand.amberDeep
        else -> Brand.skySoft to Brand.skyDeep
    }

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 14.dp, vertical = 13.dp),
        verticalAlignment = Alignment.Top
    ) {
        Box(
            modifier = Modifier
                .size(32.dp)
                .clip(CircleShape)
                .background(container),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = severityIcon(event.severity),
                contentDescription = null,
                tint = tint,
                modifier = Modifier.size(17.dp)
            )
        }

        Spacer(Modifier.width(12.dp))

        Column(modifier = Modifier.weight(1f)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    text = event.title,
                    color = Brand.textPrimary,
                    fontSize = 14.sp,
                    fontWeight = if (event.read) FontWeight.Medium else FontWeight.SemiBold,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f, fill = false)
                )
                if (!event.read) {
                    Spacer(Modifier.width(8.dp))
                    Box(
                        modifier = Modifier
                            .size(7.dp)
                            .clip(CircleShape)
                            .background(Brand.sky)
                    )
                }
            }

            event.description?.takeIf { it.isNotBlank() }?.let {
                Spacer(Modifier.height(3.dp))
                Text(
                    text = it,
                    color = Brand.textSecondary,
                    fontSize = 12.5.sp,
                    lineHeight = 17.sp,
                    maxLines = 3,
                    overflow = TextOverflow.Ellipsis
                )
            }

            Spacer(Modifier.height(4.dp))
            Text(
                text = listOfNotNull(
                    formatRelativeTime(event.createdAt),
                    event.ipAddress,
                    event.deviceName
                ).joinToString(" · "),
                color = Brand.textTertiary,
                fontSize = 11.5.sp,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
        }
    }
}

@Composable
private fun EmptyCard(text: String) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = Brand.card,
        border = BorderStroke(1.dp, Brand.border),
        modifier = Modifier.fillMaxWidth()
    ) {
        Text(
            text = text,
            color = Brand.textSecondary,
            fontSize = 13.sp,
            lineHeight = 18.sp,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 16.dp)
        )
    }
}

@Composable
private fun NoteCard() {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 8.dp),
        verticalAlignment = Alignment.Top
    ) {
        Icon(
            imageVector = Icons.Outlined.Lock,
            contentDescription = null,
            tint = Brand.textTertiary,
            modifier = Modifier
                .padding(top = 1.dp)
                .size(15.dp)
        )
        Spacer(Modifier.width(8.dp))
        Text(
            text = stringResource(R.string.devices_note),
            color = Brand.textTertiary,
            fontSize = 11.5.sp,
            lineHeight = 16.sp
        )
    }
}

@Composable
private fun LoadingState(modifier: Modifier = Modifier) {
    Column(
        modifier = modifier
            .fillMaxSize()
            .padding(20.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Surface(
            shape = RoundedCornerShape(20.dp),
            color = Brand.cardAlt,
            modifier = Modifier
                .fillMaxWidth()
                .height(86.dp)
        ) {}

        repeat(2) {
            Surface(
                shape = RoundedCornerShape(18.dp),
                color = Brand.cardAlt,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(72.dp)
            ) {}
        }

        Surface(
            shape = RoundedCornerShape(18.dp),
            color = Brand.cardAlt,
            modifier = Modifier
                .fillMaxWidth()
                .height(180.dp)
        ) {}
    }
}

// ────────────────────────────────────────────────────────────────────────────
// Pemetaan kecil (satu tempat, tidak tersebar di composable)
// ────────────────────────────────────────────────────────────────────────────

private fun platformIcon(platform: String): ImageVector = when (platform) {
    "android", "ios" -> Icons.Outlined.PhoneAndroid
    "web" -> Icons.Outlined.Laptop
    else -> Icons.Outlined.DevicesOther
}

@Composable
private fun platformLabel(platform: String): String = when (platform) {
    "android" -> stringResource(R.string.devices_platform_android)
    "ios" -> stringResource(R.string.devices_platform_ios)
    "web" -> stringResource(R.string.devices_platform_web)
    else -> stringResource(R.string.devices_platform_web)
}

@Composable
private fun metaLine(device: AuthDeviceDto): String {
    val lastActive = device.lastSeenAt
        ?.let { stringResource(R.string.devices_last_active, formatRelativeTime(it)) }
        ?: stringResource(R.string.devices_never_active)

    val parts = buildList {
        add(platformLabel(device.platform))
        add(lastActive)
        device.ipAddress?.takeIf { it.isNotBlank() }?.let { add(it) }
    }

    return parts.joinToString(" · ")
}

private fun severityIcon(severity: String): ImageVector = when (severity) {
    "critical" -> Icons.Outlined.ErrorOutline
    "warning" -> Icons.Outlined.WarningAmber
    else -> Icons.Outlined.Info
}
