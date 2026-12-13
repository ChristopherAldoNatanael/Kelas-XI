package com.christopheraldoo.petheal.ui.components

import com.christopheraldoo.petheal.ui.theme.PetHealRadius
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Security
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.data.model.CaptchaChallenge
import com.christopheraldoo.petheal.ui.theme.Brand

/**
 * Kolom verifikasi keamanan (audit A1).
 *
 * Dipakai di dua tempat dengan perilaku berbeda:
 * - Register: selalu tampil (mencegah pendaftaran & email bombing massal).
 * - Login: hanya tampil setelah server meminta (3x gagal), supaya pengguna
 *   normal tidak dihambat.
 *
 * Soal berasal dari server dan hanya berlaku sekali, karena itu setiap kali
 * percobaan gagal tombol "ganti soal" harus dipakai lagi.
 */
@Composable
fun CaptchaField(
    challenge: CaptchaChallenge?,
    value: String,
    onValueChange: (String) -> Unit,
    onRefresh: () -> Unit,
    error: String? = null,
    isRefreshing: Boolean = false,
    enabled: Boolean = true,
    modifier: Modifier = Modifier
) {
    Column(modifier = modifier.fillMaxWidth()) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Icon(
                imageVector = Icons.Filled.Security,
                contentDescription = null,
                tint = Brand.successDeep,
                modifier = Modifier.size(16.dp)
            )
            Spacer(Modifier.width(6.dp))
            Text(
                text = "VERIFIKASI KEAMANAN",
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                letterSpacing = 1.1.sp,
                color = Brand.successDeep,
                modifier = Modifier.weight(1f)
            )
            // Target sentuh 48dp walau ikonnya kecil.
            IconButton(
                onClick = onRefresh,
                enabled = enabled && !isRefreshing,
                modifier = Modifier.heightIn(min = Dimens.MinTouchTarget).size(40.dp)
            ) {
                if (isRefreshing) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(15.dp),
                        strokeWidth = 2.dp,
                        color = Brand.successDeep
                    )
                } else {
                    Icon(
                        imageVector = Icons.Filled.Refresh,
                        contentDescription = "Ganti soal verifikasi",
                        tint = Brand.textSecondary,
                        modifier = Modifier.size(17.dp)
                    )
                }
            }
        }

        Spacer(Modifier.height(8.dp))

        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Box(
                modifier = Modifier
                    .weight(1f)
                    .clip(RoundedCornerShape(PetHealRadius.md))
                    .background(Brand.primaryWash)
                    .border(1.dp, Brand.primary.copy(alpha = 0.35f), RoundedCornerShape(PetHealRadius.md))
                    .padding(horizontal = 14.dp, vertical = 14.dp),
                contentAlignment = Alignment.Center
            ) {
                Text(
                    text = challenge?.prompt ?: "Memuat soal…",
                    fontSize = 17.sp,
                    fontWeight = FontWeight.Bold,
                    letterSpacing = 0.6.sp,
                    color = Brand.successDeep
                )
            }

            OutlinedTextField(
                value = value,
                onValueChange = { input ->
                    // Hanya angka; soal aritmetika tidak butuh karakter lain.
                    onValueChange(input.filter { it.isDigit() }.take(4))
                },
                modifier = Modifier
                    .width(104.dp)
                    .heightIn(min = Dimens.MinTouchTarget),
                singleLine = true,
                enabled = enabled && challenge != null,
                isError = error != null,
                placeholder = { Text("Jawab", fontSize = 14.sp, color = Brand.textTertiary) },
                textStyle = androidx.compose.ui.text.TextStyle(
                    fontSize = 17.sp,
                    fontWeight = FontWeight.SemiBold,
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center
                ),
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                shape = RoundedCornerShape(PetHealRadius.md),
                colors = OutlinedTextFieldDefaults.colors(
                    focusedBorderColor = Brand.primary,
                    unfocusedBorderColor = Brand.borderStrong,
                    focusedContainerColor = Brand.card,
                    unfocusedContainerColor = Brand.card
                )
            )
        }

        if (error != null) {
            Spacer(Modifier.height(6.dp))
            Text(
                text = error,
                fontSize = 12.sp,
                color = Brand.danger,
                modifier = Modifier.padding(start = 2.dp)
            )
        } else {
            Spacer(Modifier.height(6.dp))
            Text(
                text = "Soal ini melindungi akun dari percobaan otomatis.",
                fontSize = 11.5.sp,
                color = Brand.textTertiary,
                modifier = Modifier.padding(start = 2.dp)
            )
        }
    }
}
