package com.christopheraldoo.petheal.ui.components

import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.outlined.RadioButtonUnchecked
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.ui.theme.ErrorStrong
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.SuccessDeep
import com.christopheraldoo.petheal.ui.theme.Tertiary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.util.SecurityInputs

/**
 * Indikator kekuatan kata sandi — satu komponen untuk semua layar
 * (daftar akun dan atur ulang sandi).
 *
 * Bentuknya sama dengan indikator di panel web: tiga batang, satu label
 * status (Belum diisi / Lemah / Sedang / Aman), lalu checklist lima syarat.
 * Semua penilaian berasal dari [SecurityInputs]; server tetap penentu akhir.
 */
@Composable
fun PasswordStrengthMeter(
    password: String,
    modifier: Modifier = Modifier,
    showRules: Boolean = true,
) {
    val rules = SecurityInputs.passwordRules(password)
    val passed = rules.count { it.satisfied }
    val started = password.isNotEmpty()

    // Level 0..3 disamakan dengan panel web (lib/password-strength).
    val level = when {
        !started -> 0
        passed <= 3 -> 1
        passed == 4 -> 2
        else -> 3
    }

    val activeColor = when (level) {
        0 -> Outline
        1 -> ErrorStrong
        2 -> Tertiary
        else -> SuccessDeep
    }

    val statusText = when (level) {
        0 -> R.string.pw_strength_empty
        1 -> R.string.pw_strength_weak
        2 -> R.string.pw_strength_medium
        else -> R.string.pw_strength_strong
    }

    Column(modifier = modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Row(
                modifier = Modifier.weight(1f),
                horizontalArrangement = Arrangement.spacedBy(6.dp)
            ) {
                repeat(3) { index ->
                    val filled = started && index < level
                    val color by animateColorAsState(
                        targetValue = if (filled) activeColor else Outline,
                        animationSpec = tween(220),
                        label = "pw-strength-$index"
                    )
                    Box(
                        modifier = Modifier
                            .weight(1f)
                            .height(4.dp)
                            .clip(RoundedCornerShape(50))
                            .background(color)
                    )
                }
            }

            Spacer(modifier = Modifier.width(8.dp))

            Text(
                text = stringResource(statusText),
                fontSize = 11.sp,
                fontWeight = FontWeight.Bold,
                color = if (level >= 3) SuccessDeep else TextSecondary
            )
        }

        if (!showRules) return@Column

        Spacer(modifier = Modifier.height(7.dp))

        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            rules.forEach { rule ->
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(
                        imageVector = if (rule.satisfied) Icons.Filled.CheckCircle
                        else Icons.Outlined.RadioButtonUnchecked,
                        contentDescription = null,
                        tint = if (rule.satisfied) SuccessDeep else Outline,
                        modifier = Modifier.size(13.dp)
                    )
                    Spacer(modifier = Modifier.width(6.dp))
                    Text(
                        text = stringResource(ruleLabel(rule.key)),
                        fontSize = 11.5.sp,
                        color = if (rule.satisfied) SuccessDeep else TextSecondary
                    )
                }
            }
        }
    }
}

/** Label terjemahan per kunci syarat dari [SecurityInputs.passwordRules]. */
private fun ruleLabel(key: String): Int = when (key) {
    "length" -> R.string.pw_rule_length
    "upper" -> R.string.pw_rule_upper
    "lower" -> R.string.pw_rule_lower
    "digit" -> R.string.pw_rule_digit
    else -> R.string.pw_rule_common
}
