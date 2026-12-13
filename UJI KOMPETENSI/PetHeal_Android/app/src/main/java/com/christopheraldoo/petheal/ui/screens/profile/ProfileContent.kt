package com.christopheraldoo.petheal.ui.screens.profile

import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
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
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.Biotech
import androidx.compose.material.icons.outlined.ChatBubbleOutline
import androidx.compose.material.icons.outlined.ChevronRight
import androidx.compose.material.icons.outlined.DeleteOutline
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.FamilyRestroom
import androidx.compose.material.icons.outlined.HelpOutline
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Lock
import androidx.compose.material.icons.outlined.Logout
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.BuildConfig
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.util.MediumImage
import com.christopheraldoo.petheal.util.buildPhotoUrl
import com.christopheraldoo.petheal.util.formatPhoneForDisplay
import java.text.SimpleDateFormat
import java.util.Locale

/**
 * Isi halaman Profil (tab "Profil").
 *
 * Dipisah dari [ProfileScreen] agar berkas layar tetap fokus pada state, dialog,
 * dan unggah foto. Semua data yang tampil berasal dari server / DataStore —
 * tidak ada angka atau label dekoratif yang tidak punya sumber.
 *
 * Urutan blok (dipilih agar pengguna menemukan hal yang sering dipakai lebih
 * dulu, dan aksi berisiko paling bawah):
 * 1. Identitas (foto, nama, email, tipe akun, sejak kapan)
 * 2. Aktivitas cepat (notifikasi, pesan, layanan, hasil lab)
 * 3. Data akun (telepon, tipe akun, tanggal bergabung)
 * 4. Pengaturan (rekening refund, keluarga, privasi, bantuan, tentang)
 * 5. Sesi (keluar, hapus akun) + versi aplikasi
 */
@Composable
internal fun ProfileContent(
    state: ProfileUiState,
    isPhotoBusy: Boolean,
    previewPhotoUri: Uri?,
    onChangePhoto: () -> Unit,
    onEditProfile: () -> Unit,
    onOpenNotifications: () -> Unit,
    onOpenChats: () -> Unit,
    onOpenServiceRequests: () -> Unit,
    onOpenLabResults: () -> Unit,
    onOpenRefundAccount: () -> Unit,
    onOpenCaregivers: () -> Unit,
    onOpenPrivacy: () -> Unit,
    onOpenHelp: () -> Unit,
    onOpenAbout: () -> Unit,
    onLogout: () -> Unit,
    onDeleteAccount: () -> Unit,
    modifier: Modifier = Modifier
) {
    Column(
        modifier = modifier
            .fillMaxSize()
            .background(Brand.page)
            .statusBarsPadding()
            .verticalScroll(rememberScrollState())
            .padding(bottom = 132.dp)
    ) {
        ProfileHeader()

        Column(modifier = Modifier.padding(horizontal = 20.dp)) {
            Spacer(Modifier.height(16.dp))

            IdentityCard(
                state = state,
                isPhotoBusy = isPhotoBusy,
                previewPhotoUri = previewPhotoUri,
                onChangePhoto = onChangePhoto,
                onEditProfile = onEditProfile
            )

            Spacer(Modifier.height(20.dp))

            QuickActionStrip(
                onOpenNotifications = onOpenNotifications,
                onOpenChats = onOpenChats,
                onOpenServiceRequests = onOpenServiceRequests,
                onOpenLabResults = onOpenLabResults
            )

            Spacer(Modifier.height(24.dp))

            SectionLabel(stringResource(R.string.profile_section_account))
            SurfaceCard {
                InfoRow(
                    label = stringResource(R.string.profile_label_phone),
                    value = state.user?.phone?.takeIf { it.isNotBlank() }
                        ?.let(::formatPhoneForDisplay)
                        ?: stringResource(R.string.profile_value_empty)
                )
                if (state.user?.phone.isNullOrBlank() && state.user?.id != null) {
                    InlinePrompt(
                        text = stringResource(R.string.profile_phone_hint),
                        action = stringResource(R.string.profile_action_complete),
                        onClick = onEditProfile
                    )
                }
                RowDivider(startInset = 16.dp)
                InfoRow(
                    label = stringResource(R.string.profile_label_account_type),
                    value = roleLabel(state.user?.role)
                )
                RowDivider(startInset = 16.dp)
                InfoRow(
                    label = stringResource(R.string.profile_label_member_since),
                    value = membershipDate(state.user?.createdAt)
                        ?: stringResource(R.string.profile_value_empty)
                )
            }

            Spacer(Modifier.height(24.dp))

            SectionLabel(stringResource(R.string.profile_section_settings))
            SurfaceCard {
                SettingRow(
                    icon = Icons.Outlined.AccountBalance,
                    title = stringResource(R.string.profile_row_refund_title),
                    subtitle = refundSummary(state),
                    onClick = onOpenRefundAccount
                )
                RowDivider()
                SettingRow(
                    icon = Icons.Outlined.FamilyRestroom,
                    title = stringResource(R.string.profile_row_family_title),
                    subtitle = stringResource(R.string.profile_row_family_subtitle),
                    onClick = onOpenCaregivers
                )
                RowDivider()
                SettingRow(
                    icon = Icons.Outlined.Lock,
                    title = stringResource(R.string.profile_row_privacy_title),
                    subtitle = stringResource(R.string.profile_row_privacy_subtitle),
                    onClick = onOpenPrivacy
                )
                RowDivider()
                SettingRow(
                    icon = Icons.Outlined.HelpOutline,
                    title = stringResource(R.string.profile_row_help_title),
                    subtitle = stringResource(R.string.profile_row_help_subtitle),
                    onClick = onOpenHelp
                )
                RowDivider()
                SettingRow(
                    icon = Icons.Outlined.Info,
                    title = stringResource(R.string.profile_row_about_title),
                    subtitle = stringResource(R.string.profile_row_about_subtitle),
                    onClick = onOpenAbout
                )
            }

            Spacer(Modifier.height(24.dp))

            SectionLabel(stringResource(R.string.profile_section_session))
            SurfaceCard {
                SettingRow(
                    icon = Icons.Outlined.Logout,
                    title = stringResource(R.string.profile_row_logout_title),
                    subtitle = stringResource(R.string.profile_row_logout_subtitle),
                    onClick = onLogout
                )
                RowDivider()
                SettingRow(
                    icon = Icons.Outlined.DeleteOutline,
                    title = stringResource(R.string.profile_row_delete_title),
                    subtitle = stringResource(R.string.profile_row_delete_subtitle),
                    onClick = onDeleteAccount,
                    destructive = true
                )
            }

            Spacer(Modifier.height(24.dp))

            Text(
                text = stringResource(R.string.profile_footer_version, BuildConfig.VERSION_NAME),
                fontSize = 11.sp,
                color = Brand.textTertiary,
                textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth()
            )

            Spacer(Modifier.height(8.dp))
        }
    }
}

// ─── Header ───────────────────────────────────────────────────────────────────

@Composable
private fun ProfileHeader() {
    Column(modifier = Modifier.padding(horizontal = 20.dp)) {
        Spacer(Modifier.height(12.dp))
        Text(
            text = stringResource(R.string.profile_title),
            fontSize = 24.sp,
            fontWeight = FontWeight.Bold,
            letterSpacing = (-0.3).sp,
            color = Brand.textPrimary
        )
        Spacer(Modifier.height(4.dp))
        Text(
            text = stringResource(R.string.profile_subtitle),
            fontSize = 13.sp,
            color = Brand.textSecondary
        )
    }
}

// ─── Identitas ────────────────────────────────────────────────────────────────

@Composable
private fun IdentityCard(
    state: ProfileUiState,
    isPhotoBusy: Boolean,
    previewPhotoUri: Uri?,
    onChangePhoto: () -> Unit,
    onEditProfile: () -> Unit
) {
    val shape = RoundedCornerShape(20.dp)
    val user = state.user
    val showSkeleton = state.isLoading && user == null

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .background(Brand.card)
            .border(1.dp, Brand.border, shape)
            .padding(16.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Avatar(
            photoUrl = buildPhotoUrl(user?.photo),
            previewUri = previewPhotoUri,
            isBusy = isPhotoBusy,
            placeholder = showSkeleton,
            onClick = onChangePhoto
        )

        Spacer(Modifier.width(14.dp))

        Column(modifier = Modifier.weight(1f)) {
            if (showSkeleton) {
                SkeletonBlock(width = 132.dp, height = 16.dp)
                Spacer(Modifier.height(8.dp))
                SkeletonBlock(width = 176.dp, height = 12.dp)
            } else {
                Text(
                    text = user?.name?.takeIf { it.isNotBlank() }
                        ?: stringResource(R.string.profile_name_fallback),
                    fontSize = 17.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = Brand.textPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Spacer(Modifier.height(3.dp))
                Text(
                    text = user?.email.orEmpty(),
                    fontSize = 12.5.sp,
                    color = Brand.textSecondary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Spacer(Modifier.height(9.dp))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    RoleChip(label = roleLabel(user?.role))
                    membershipDate(user?.createdAt)?.let { since ->
                        Spacer(Modifier.width(8.dp))
                        Text(
                            text = stringResource(R.string.profile_member_since_short, since),
                            fontSize = 11.sp,
                            color = Brand.textTertiary,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                }
            }
        }

        Spacer(Modifier.width(8.dp))

        Row(
            modifier = Modifier
                .heightIn(min = 40.dp)
                .clip(RoundedCornerShape(12.dp))
                .background(Brand.cardAlt)
                .clickable(onClick = onEditProfile)
                .padding(horizontal = 12.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(
                imageVector = Icons.Outlined.Edit,
                contentDescription = null,
                tint = Brand.textSecondary,
                modifier = Modifier.size(14.dp)
            )
            Spacer(Modifier.width(5.dp))
            Text(
                text = stringResource(R.string.profile_action_edit_short),
                fontSize = 12.5.sp,
                fontWeight = FontWeight.Medium,
                color = Brand.textSecondary,
                maxLines = 1
            )
        }
    }
}

@Composable
private fun Avatar(
    photoUrl: String?,
    previewUri: Uri?,
    isBusy: Boolean,
    placeholder: Boolean,
    onClick: () -> Unit
) {
    Box(
        modifier = Modifier
            .size(66.dp)
            .clip(CircleShape)
            .background(if (placeholder) Brand.slateSoft else Brand.primaryWash)
            .border(1.5.dp, Brand.primarySoft, CircleShape)
            .clickable(onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        val model: Any? = previewUri ?: photoUrl
        if (model != null) {
            MediumImage(
                model = model,
                contentDescription = stringResource(R.string.profile_avatar),
                contentScale = ContentScale.Crop,
                modifier = Modifier
                    .fillMaxSize()
                    .clip(CircleShape)
            )
        } else if (!placeholder) {
            Icon(
                imageVector = Icons.Outlined.Person,
                contentDescription = stringResource(R.string.profile_avatar),
                tint = Brand.primaryDeep,
                modifier = Modifier.size(30.dp)
            )
        }
        if (isBusy) {
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .clip(CircleShape)
                    .background(Brand.textPrimary.copy(alpha = 0.42f)),
                contentAlignment = Alignment.Center
            ) {
                CircularProgressIndicator(
                    color = Color.White,
                    strokeWidth = 2.5.dp,
                    modifier = Modifier.size(22.dp)
                )
            }
        }
    }
}

@Composable
private fun RoleChip(label: String) {
    Box(
        modifier = Modifier
            .clip(RoundedCornerShape(6.dp))
            .background(Brand.primaryWash)
            .padding(horizontal = 8.dp, vertical = 3.dp)
    ) {
        Text(
            text = label,
            fontSize = 11.sp,
            fontWeight = FontWeight.Medium,
            color = Brand.primaryDeep,
            maxLines = 1
        )
    }
}

// ─── Aktivitas cepat ──────────────────────────────────────────────────────────

@Composable
private fun QuickActionStrip(
    onOpenNotifications: () -> Unit,
    onOpenChats: () -> Unit,
    onOpenServiceRequests: () -> Unit,
    onOpenLabResults: () -> Unit
) {
    SurfaceCard {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(vertical = 12.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            QuickAction(
                icon = Icons.Outlined.Notifications,
                label = stringResource(R.string.profile_quick_notifications),
                onClick = onOpenNotifications,
                modifier = Modifier.weight(1f)
            )
            QuickDivider()
            QuickAction(
                icon = Icons.Outlined.ChatBubbleOutline,
                label = stringResource(R.string.profile_quick_messages),
                onClick = onOpenChats,
                modifier = Modifier.weight(1f)
            )
            QuickDivider()
            QuickAction(
                icon = Icons.Outlined.SupportAgent,
                label = stringResource(R.string.profile_quick_services),
                onClick = onOpenServiceRequests,
                modifier = Modifier.weight(1f)
            )
            QuickDivider()
            QuickAction(
                icon = Icons.Outlined.Biotech,
                label = stringResource(R.string.profile_quick_lab),
                onClick = onOpenLabResults,
                modifier = Modifier.weight(1f)
            )
        }
    }
}

@Composable
private fun QuickAction(
    icon: ImageVector,
    label: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Column(
        modifier = modifier
            .heightIn(min = 56.dp)
            .clip(RoundedCornerShape(12.dp))
            .clickable(onClick = onClick)
            .padding(vertical = 2.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            modifier = Modifier
                .size(38.dp)
                .clip(RoundedCornerShape(11.dp))
                .background(Brand.primaryWash),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = Brand.primaryDeep,
                modifier = Modifier.size(19.dp)
            )
        }
        Spacer(Modifier.height(7.dp))
        Text(
            text = label,
            fontSize = 11.5.sp,
            color = Brand.textSecondary,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun QuickDivider() {
    Box(
        modifier = Modifier
            .width(1.dp)
            .height(34.dp)
            .background(Brand.border)
    )
}

// ─── Baris & kartu ────────────────────────────────────────────────────────────

@Composable
private fun SurfaceCard(content: @Composable androidx.compose.foundation.layout.ColumnScope.() -> Unit) {
    val shape = RoundedCornerShape(18.dp)
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .background(Brand.card)
            .border(1.dp, Brand.border, shape),
        content = content
    )
}

@Composable
private fun SectionLabel(text: String) {
    Text(
        text = text.uppercase(),
        fontSize = 11.sp,
        fontWeight = FontWeight.SemiBold,
        letterSpacing = 0.9.sp,
        color = Brand.textTertiary,
        modifier = Modifier.padding(start = 4.dp, bottom = 8.dp)
    )
}

@Composable
private fun SettingRow(
    icon: ImageVector,
    title: String,
    subtitle: String? = null,
    onClick: () -> Unit,
    destructive: Boolean = false
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onClick)
            .padding(horizontal = 16.dp, vertical = 13.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Box(
            modifier = Modifier
                .size(34.dp)
                .clip(RoundedCornerShape(10.dp))
                .background(if (destructive) Brand.roseSoft else Brand.cardAlt),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = if (destructive) Brand.danger else Brand.textSecondary,
                modifier = Modifier.size(17.dp)
            )
        }

        Spacer(Modifier.width(12.dp))

        Column(modifier = Modifier.weight(1f)) {
            Text(
                text = title,
                fontSize = 14.sp,
                fontWeight = FontWeight.Medium,
                color = if (destructive) Brand.danger else Brand.textPrimary,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            if (!subtitle.isNullOrBlank()) {
                Spacer(Modifier.height(2.dp))
                Text(
                    text = subtitle,
                    fontSize = 12.sp,
                    color = Brand.textSecondary,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }

        Spacer(Modifier.width(8.dp))

        Icon(
            imageVector = Icons.Outlined.ChevronRight,
            contentDescription = null,
            tint = Brand.textTertiary,
            modifier = Modifier.size(18.dp)
        )
    }
}

@Composable
private fun InfoRow(label: String, value: String) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 14.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(
            text = label,
            fontSize = 13.sp,
            color = Brand.textSecondary,
            modifier = Modifier.weight(1f)
        )
        Spacer(Modifier.width(12.dp))
        Text(
            text = value,
            fontSize = 13.5.sp,
            fontWeight = FontWeight.Medium,
            color = Brand.textPrimary,
            textAlign = TextAlign.End,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis
        )
    }
}

@Composable
private fun InlinePrompt(text: String, action: String, onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(Brand.amberSoft)
            .clickable(onClick = onClick)
            .padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Text(
            text = text,
            fontSize = 12.sp,
            color = Brand.amberText,
            modifier = Modifier.weight(1f)
        )
        Spacer(Modifier.width(10.dp))
        Text(
            text = action,
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = Brand.amberText
        )
    }
}

@Composable
private fun RowDivider(startInset: androidx.compose.ui.unit.Dp = 62.dp) {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = startInset)
            .height(1.dp)
            .background(Brand.border)
    )
}

@Composable
private fun SkeletonBlock(width: androidx.compose.ui.unit.Dp, height: androidx.compose.ui.unit.Dp) {
    Box(
        modifier = Modifier
            .width(width)
            .height(height)
            .clip(RoundedCornerShape(4.dp))
            .background(Brand.slateSoft)
    )
}

// ─── Data turunan ─────────────────────────────────────────────────────────────

@Composable
private fun roleLabel(role: String?): String = when (role?.lowercase()) {
    "doctor" -> stringResource(R.string.profile_role_doctor)
    "admin", "clinic_admin" -> stringResource(R.string.profile_role_clinic_admin)
    "super_admin" -> stringResource(R.string.profile_role_super_admin)
    else -> stringResource(R.string.profile_role_owner)
}

/** `created_at` ISO dari API → "Jan 2026"; null bila data belum tersedia. */
private fun membershipDate(createdAt: String?): String? {
    if (createdAt.isNullOrBlank()) return null
    return runCatching {
        val parser = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.US)
        val date = parser.parse(createdAt.take(19)) ?: return null
        SimpleDateFormat("MMM yyyy", Locale("id", "ID")).format(date)
    }.getOrNull()
}

/**
 * Ringkasan rekening refund: bank + nomor tersamar + status jujur dari
 * server. Tidak ada label "terverifikasi bank".
 */
@Composable
private fun refundSummary(state: ProfileUiState): String {
    val account = state.user?.refundAccounts
        ?.firstOrNull { it.isPrimary }
        ?: state.user?.refundAccounts?.firstOrNull()
        ?: return stringResource(R.string.profile_row_refund_empty)

    val bank = account.bank?.bankName?.takeIf { it.isNotBlank() }
        ?: account.bank?.shortName?.takeIf { it.isNotBlank() }
        ?: return stringResource(R.string.profile_row_refund_empty)
    val masked = account.accountNumberMasked.orEmpty()

    return if (account.verificationStatus == "pending_review") {
        stringResource(R.string.profile_row_refund_pending, bank, masked)
    } else {
        stringResource(R.string.profile_row_refund_summary, bank, masked)
    }
}
