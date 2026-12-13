package com.christopheraldoo.petheal.ui.screens.profile

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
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
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.outlined.AccountBalance
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.KeyboardArrowDown
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TextFieldDefaults
import androidx.compose.material3.rememberModalBottomSheetState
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
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.data.model.BankDto
import com.christopheraldoo.petheal.data.model.RefundAccountData
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware

/**
 * Rekening pengembalian dana.
 *
 * Layar ini jujur soal batasannya: format diperiksa server, nama pemilik
 * diketik pengguna, dan tidak ada indikator "terverifikasi bank".
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun RefundAccountSheet(
    profileName: String?,
    onDismiss: () -> Unit,
    onSaved: () -> Unit,
    viewModel: RefundAccountViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    var showBankPicker by remember { mutableStateOf(false) }
    var pendingDelete by remember { mutableStateOf<RefundAccountData?>(null) }

    LaunchedEffect(Unit) { viewModel.start(profileName) }

    LaunchedEffect(state.saved) {
        if (state.saved) {
            viewModel.clearSavedFlag()
            onSaved()
        }
    }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = Brand.card,
        dragHandle = { BottomSheetHandle() }
    ) {
        LazyColumn(
            modifier = Modifier
                .fillMaxWidth()
                .imePadding()
                .navigationBarsPadding(),
            contentPadding = PaddingValues(start = 20.dp, end = 20.dp, bottom = 24.dp)
        ) {
            item { Header(onDismiss) }

            if (state.policyNote.isNotBlank()) {
                item {
                    Spacer(Modifier.height(12.dp))
                    PolicyNote(state.policyNote)
                }
            }

            item {
                Spacer(Modifier.height(22.dp))
                SectionLabel(stringResource(R.string.refund_saved_section))
                Spacer(Modifier.height(8.dp))
            }

            when {
                state.isLoadingAccounts -> item { AccountsLoading() }
                state.accountsError != null -> item {
                    AccountsError(state.accountsError.orEmpty(), viewModel::retryAccounts)
                }
                state.accounts.isEmpty() -> item { EmptyAccounts() }
                else -> items(state.accounts, key = { it.id }) { account ->
                    AccountCard(
                        account = account,
                        busy = state.busyAccountId == account.id,
                        onPrimary = { viewModel.setPrimary(account) },
                        onEdit = { viewModel.startEdit(account) },
                        onDelete = { pendingDelete = account }
                    )
                    Spacer(Modifier.height(8.dp))
                }
            }

            state.actionError?.let { message ->
                item {
                    Spacer(Modifier.height(6.dp))
                    InlineError(message)
                }
            }

            item {
                Spacer(Modifier.height(18.dp))
                Box(
                    Modifier
                        .fillMaxWidth()
                        .height(1.dp)
                        .background(Brand.border)
                )
                Spacer(Modifier.height(18.dp))
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = stringResource(
                            if (state.isEditing) R.string.refund_form_edit_title else R.string.refund_form_add_title
                        ),
                        fontSize = 15.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Brand.textPrimary,
                        modifier = Modifier.weight(1f)
                    )
                    if (state.isEditing) {
                        TextButton(onClick = viewModel::cancelEdit) {
                            Text(stringResource(R.string.refund_cancel), fontSize = 12.5.sp, color = Brand.textSecondary)
                        }
                    }
                }
                if (state.isEditing) {
                    Spacer(Modifier.height(2.dp))
                    Text(
                        text = stringResource(R.string.refund_form_edit_hint),
                        fontSize = 11.5.sp,
                        lineHeight = 16.sp,
                        color = Brand.textTertiary
                    )
                }
                Spacer(Modifier.height(12.dp))
            }

            item {
                FieldLabel(stringResource(R.string.refund_bank_label))
                BankSelector(
                    bank = state.selectedBank,
                    isLoading = state.isLoadingBanks,
                    error = state.banksError,
                    onClick = {
                        if (!state.isLoadingBanks && state.banksError == null) showBankPicker = true
                    },
                    onRetry = viewModel::reloadBanks
                )
            }

            item {
                Spacer(Modifier.height(14.dp))
                FieldLabel(stringResource(R.string.refund_account_label))
                AccountNumberField(
                    value = state.accountNumber,
                    bank = state.selectedBank,
                    localError = state.localNumberError,
                    isValidating = state.isValidating,
                    onValueChange = viewModel::updateAccountNumber
                )
            }

            item {
                Spacer(Modifier.height(14.dp))
                FieldLabel(stringResource(R.string.refund_holder_label))
                OutlinedTextField(
                    value = state.holderName,
                    onValueChange = viewModel::updateHolderName,
                    modifier = Modifier.fillMaxWidth(),
                    placeholder = {
                        Text(stringResource(R.string.refund_holder_placeholder), fontSize = 13.5.sp)
                    },
                    singleLine = true,
                    shape = RoundedCornerShape(14.dp),
                    textStyle = androidx.compose.ui.text.TextStyle(fontSize = 14.5.sp, fontWeight = FontWeight.Medium),
                    supportingText = {
                        Text(stringResource(R.string.refund_holder_hint), fontSize = 11.sp, lineHeight = 15.sp)
                    },
                    colors = refundFieldColors()
                )
            }

            if (state.showNameWarning) {
                item {
                    Spacer(Modifier.height(10.dp))
                    WarningCard(state.validation?.nameWarning.orEmpty())
                }
            }

            item {
                Spacer(Modifier.height(14.dp))
                OwnershipRow(
                    checked = state.ownershipConfirmed,
                    onCheckedChange = viewModel::setOwnershipConfirmed
                )
            }

            item {
                Spacer(Modifier.height(14.dp))
                if (!state.validationMatchesInput) {
                    Button(
                        onClick = viewModel::validate,
                        enabled = state.canValidate,
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(48.dp),
                        shape = RoundedCornerShape(14.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = Brand.primaryDeep,
                            contentColor = Color.White,
                            disabledContainerColor = Brand.slateSoft,
                            disabledContentColor = Brand.textTertiary
                        )
                    ) {
                        if (state.isValidating) {
                            CircularProgressIndicator(Modifier.size(18.dp), color = Color.White, strokeWidth = 2.dp)
                            Spacer(Modifier.width(10.dp))
                            Text(stringResource(R.string.refund_validating), fontSize = 14.sp)
                        } else {
                            Text(stringResource(R.string.refund_validate_cta), fontSize = 14.sp, fontWeight = FontWeight.SemiBold)
                        }
                    }
                } else {
                    ValidationCard(state)
                }

                (state.validationError ?: state.saveError)?.let { message ->
                    Spacer(Modifier.height(10.dp))
                    InlineError(message)
                }
            }

            if (state.validationMatchesInput) {
                item {
                    Spacer(Modifier.height(16.dp))
                    Button(
                        onClick = viewModel::save,
                        enabled = state.canSave,
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(50.dp),
                        shape = RoundedCornerShape(14.dp),
                        colors = ButtonDefaults.buttonColors(
                            containerColor = Brand.primaryDeep,
                            contentColor = Color.White,
                            disabledContainerColor = Brand.slateSoft,
                            disabledContentColor = Brand.textTertiary
                        )
                    ) {
                        if (state.isSaving) {
                            CircularProgressIndicator(Modifier.size(18.dp), color = Color.White, strokeWidth = 2.dp)
                        } else {
                            Text(stringResource(R.string.refund_save_cta), fontWeight = FontWeight.SemiBold, fontSize = 14.5.sp)
                        }
                    }
                    Spacer(Modifier.height(12.dp))
                    Text(
                        text = stringResource(R.string.refund_note),
                        fontSize = 11.sp,
                        lineHeight = 15.sp,
                        color = Brand.textTertiary
                    )
                }
            }
        }
    }

    if (showBankPicker) {
        BankPickerSheet(
            banks = state.banks,
            selectedCode = state.selectedBank?.code,
            onSelect = {
                viewModel.selectBank(it)
                showBankPicker = false
            },
            onDismiss = { showBankPicker = false }
        )
    }

    pendingDelete?.let { account ->
        AlertDialog(
            onDismissRequest = { pendingDelete = null },
            containerColor = Brand.card,
            title = {
                Text(
                    stringResource(R.string.refund_delete_title),
                    fontSize = 17.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = Brand.textPrimary
                )
            },
            text = {
                Text(
                    stringResource(
                        R.string.refund_delete_body,
                        account.bank?.bankName.orEmpty(),
                        account.accountNumberMasked.orEmpty()
                    ),
                    fontSize = 13.sp,
                    lineHeight = 19.sp,
                    color = Brand.textSecondary
                )
            },
            confirmButton = {
                TextButton(onClick = {
                    viewModel.delete(account)
                    pendingDelete = null
                }) {
                    Text(stringResource(R.string.refund_delete_confirm), color = Brand.danger, fontWeight = FontWeight.SemiBold)
                }
            },
            dismissButton = {
                TextButton(onClick = { pendingDelete = null }) {
                    Text(stringResource(R.string.refund_cancel), color = Brand.textSecondary)
                }
            }
        )
    }
}

// ─── Bagian layar ────────────────────────────────────────────────────────────

@Composable
private fun BottomSheetHandle() {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 10.dp, bottom = 6.dp),
        contentAlignment = Alignment.Center
    ) {
        Box(
            Modifier
                .width(38.dp)
                .height(4.dp)
                .clip(CircleShape)
                .background(Brand.border)
        )
    }
}

@Composable
private fun Header(onDismiss: () -> Unit) {
    Row(verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f)) {
            Text(
                stringResource(R.string.refund_title),
                fontSize = 18.sp,
                fontWeight = FontWeight.SemiBold,
                color = Brand.textPrimary
            )
            Spacer(Modifier.height(4.dp))
            Text(
                stringResource(R.string.refund_subtitle),
                fontSize = 12.5.sp,
                lineHeight = 18.sp,
                color = Brand.textSecondary
            )
        }
        IconButton(onClick = onDismiss, modifier = Modifier.size(36.dp)) {
            Icon(Icons.Filled.Close, stringResource(R.string.refund_close), tint = Brand.textSecondary, modifier = Modifier.size(19.dp))
        }
    }
}

@Composable
private fun PolicyNote(text: String) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(12.dp))
            .background(Brand.cardAlt)
            .padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.Top
    ) {
        Icon(Icons.Outlined.Info, null, tint = Brand.textTertiary, modifier = Modifier.size(15.dp))
        Spacer(Modifier.width(8.dp))
        Text(text, fontSize = 11.sp, lineHeight = 16.sp, color = Brand.textSecondary)
    }
}

@Composable
private fun SectionLabel(text: String) {
    Text(
        text = text,
        fontSize = 10.5.sp,
        fontWeight = FontWeight.SemiBold,
        letterSpacing = 0.8.sp,
        color = Brand.textTertiary,
        modifier = Modifier.padding(start = 2.dp)
    )
}

@Composable
private fun AccountsLoading() {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 16.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp, color = Brand.primary)
        Spacer(Modifier.width(10.dp))
        Text(stringResource(R.string.refund_loading_accounts), fontSize = 12.5.sp, color = Brand.textTertiary)
    }
}

@Composable
private fun AccountsError(message: String, onRetry: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(12.dp))
            .background(Brand.roseSoft)
            .padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(Icons.Outlined.ErrorOutline, null, tint = Brand.danger, modifier = Modifier.size(16.dp))
        Spacer(Modifier.width(8.dp))
        Text(message, fontSize = 12.sp, color = Brand.danger, modifier = Modifier.weight(1f))
        TextButton(onClick = onRetry) {
            Text(stringResource(R.string.refund_retry), fontSize = 12.sp, color = Brand.danger)
        }
    }
}

@Composable
private fun EmptyAccounts() {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(14.dp))
            .border(1.dp, Brand.border, RoundedCornerShape(14.dp))
            .padding(horizontal = 14.dp, vertical = 16.dp)
    ) {
        Text(
            stringResource(R.string.refund_empty_state),
            fontSize = 12.5.sp,
            lineHeight = 18.sp,
            color = Brand.textSecondary
        )
    }
}

@Composable
private fun AccountCard(
    account: RefundAccountData,
    busy: Boolean,
    onPrimary: () -> Unit,
    onEdit: () -> Unit,
    onDelete: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(Brand.cardAlt)
            .padding(horizontal = 14.dp, vertical = 12.dp)
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            BankChip(bankName = account.bank?.bankName.orEmpty(), label = account.bank?.shortName)
            Spacer(Modifier.width(10.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        text = account.bank?.bankName.orEmpty(),
                        fontSize = 13.5.sp,
                        fontWeight = FontWeight.Medium,
                        color = Brand.textPrimary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f, fill = false)
                    )
                    if (account.isPrimary) {
                        Spacer(Modifier.width(6.dp))
                        Text(
                            stringResource(R.string.refund_primary_badge),
                            fontSize = 9.5.sp,
                            fontWeight = FontWeight.Bold,
                            color = Brand.primaryDeep,
                            modifier = Modifier
                                .clip(RoundedCornerShape(6.dp))
                                .background(Brand.primaryWash)
                                .padding(horizontal = 6.dp, vertical = 2.dp)
                        )
                    }
                }
                Spacer(Modifier.height(2.dp))
                Text(
                    text = account.accountNumberMasked.orEmpty(),
                    fontSize = 13.sp,
                    letterSpacing = 0.8.sp,
                    color = Brand.textSecondary
                )
                Text(
                    text = "a.n. ${account.accountHolderName.orEmpty()}",
                    fontSize = 11.5.sp,
                    color = Brand.textTertiary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }
            if (busy) {
                CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp, color = Brand.primary)
            }
        }

        Spacer(Modifier.height(8.dp))

        Row(horizontalArrangement = Arrangement.spacedBy(4.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(
                text = account.verificationStatusLabel.orEmpty(),
                fontSize = 10.5.sp,
                color = Brand.textTertiary,
                modifier = Modifier.weight(1f)
            )
            if (!account.isPrimary) {
                TextButton(onClick = onPrimary, enabled = !busy, contentPadding = PaddingValues(horizontal = 6.dp)) {
                    Text(stringResource(R.string.refund_set_primary), fontSize = 11.sp, color = Brand.primaryDeep)
                }
            }
            TextButton(onClick = onEdit, enabled = !busy, contentPadding = PaddingValues(horizontal = 6.dp)) {
                Text(stringResource(R.string.refund_edit), fontSize = 11.sp, color = Brand.textSecondary)
            }
            TextButton(onClick = onDelete, enabled = !busy, contentPadding = PaddingValues(horizontal = 6.dp)) {
                Text(stringResource(R.string.refund_delete), fontSize = 11.sp, color = Brand.danger)
            }
        }
    }
}

@Composable
private fun FieldLabel(text: String) {
    Text(
        text = text.uppercase(),
        fontSize = 10.5.sp,
        fontWeight = FontWeight.SemiBold,
        letterSpacing = 0.8.sp,
        color = Brand.textTertiary,
        modifier = Modifier.padding(start = 2.dp, bottom = 6.dp)
    )
}

@Composable
private fun BankSelector(
    bank: BankDto?,
    isLoading: Boolean,
    error: String?,
    onClick: () -> Unit,
    onRetry: () -> Unit
) {
    val shape = RoundedCornerShape(14.dp)

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .heightIn(min = 54.dp)
            .clip(shape)
            .background(Brand.card)
            .border(1.dp, if (error != null) Brand.roseSoft else Brand.border, shape)
            .clickable(onClick = onClick)
            .padding(horizontal = 14.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        when {
            isLoading -> {
                CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp, color = Brand.primary)
                Spacer(Modifier.width(10.dp))
                Text(stringResource(R.string.refund_bank_loading), fontSize = 13.5.sp, color = Brand.textTertiary)
            }
            error != null -> {
                Icon(Icons.Outlined.ErrorOutline, null, tint = Brand.danger, modifier = Modifier.size(17.dp))
                Spacer(Modifier.width(8.dp))
                Text(
                    stringResource(R.string.refund_error_banks),
                    fontSize = 13.sp,
                    color = Brand.danger,
                    modifier = Modifier.weight(1f)
                )
                TextButton(onClick = onRetry) {
                    Text(stringResource(R.string.refund_retry), fontSize = 12.5.sp, color = Brand.primaryDeep)
                }
            }
            bank != null -> {
                BankChip(bankName = bank.name, label = bank.shortName)
                Spacer(Modifier.width(10.dp))
                Column(Modifier.weight(1f)) {
                    Text(
                        bank.name,
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Medium,
                        color = Brand.textPrimary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                    Text(
                        text = bank.categoryLabel ?: "",
                        fontSize = 11.sp,
                        color = Brand.textTertiary
                    )
                }
                Icon(Icons.Outlined.KeyboardArrowDown, null, tint = Brand.textTertiary, modifier = Modifier.size(20.dp))
            }
            else -> {
                Icon(Icons.Outlined.AccountBalance, null, tint = Brand.textTertiary, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(10.dp))
                Text(
                    stringResource(R.string.refund_bank_placeholder),
                    fontSize = 13.5.sp,
                    color = Brand.textTertiary,
                    modifier = Modifier.weight(1f)
                )
                Icon(Icons.Outlined.KeyboardArrowDown, null, tint = Brand.textTertiary, modifier = Modifier.size(20.dp))
            }
        }
    }
}

@Composable
private fun BankChip(bankName: String, label: String?) {
    val initials = (label?.takeIf { it.isNotBlank() } ?: bankName)
        .replace(Regex("[^A-Za-z0-9 ]"), " ")
        .split(" ")
        .filter { it.isNotBlank() }
        .let { words ->
            when {
                words.isEmpty() -> "BK"
                words.size == 1 -> words.first().take(2).uppercase()
                else -> words.take(2).joinToString("") { it.take(1).uppercase() }
            }
        }

    Box(
        modifier = Modifier
            .size(34.dp)
            .clip(RoundedCornerShape(10.dp))
            .background(Brand.primaryWash),
        contentAlignment = Alignment.Center
    ) {
        Text(initials, fontSize = 11.5.sp, fontWeight = FontWeight.Bold, color = Brand.primaryDeep)
    }
}

@Composable
private fun AccountNumberField(
    value: String,
    bank: BankDto?,
    localError: String?,
    isValidating: Boolean,
    onValueChange: (String) -> Unit
) {
    OutlinedTextField(
        value = value,
        onValueChange = onValueChange,
        modifier = Modifier.fillMaxWidth(),
        placeholder = {
            Text(stringResource(R.string.refund_account_placeholder), fontSize = 14.sp, letterSpacing = 1.sp)
        },
        singleLine = true,
        isError = localError != null,
        shape = RoundedCornerShape(14.dp),
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
        textStyle = androidx.compose.ui.text.TextStyle(
            fontSize = 15.sp,
            fontWeight = FontWeight.Medium,
            letterSpacing = 0.6.sp
        ),
        supportingText = {
            Text(
                text = when {
                    localError != null -> localError
                    bank != null -> stringResource(
                        R.string.refund_account_hint_bank,
                        bank.lengthHint,
                        if (bank.usesFallbackRule) "kebijakan internal PetHeal" else "aturan yang tercatat"
                    )
                    else -> stringResource(R.string.refund_account_hint)
                },
                fontSize = 11.sp,
                lineHeight = 15.sp,
                color = if (localError != null) Brand.danger else Brand.textTertiary
            )
        },
        trailingIcon = {
            if (isValidating) {
                CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp, color = Brand.primary)
            }
        },
        colors = refundFieldColors()
    )
}

@Composable
private fun OwnershipRow(checked: Boolean, onCheckedChange: (Boolean) -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(12.dp))
            .clickable { onCheckedChange(!checked) }
            .padding(vertical = 2.dp),
        verticalAlignment = Alignment.Top
    ) {
        Checkbox(
            checked = checked,
            onCheckedChange = onCheckedChange,
            colors = CheckboxDefaults.colors(checkedColor = Brand.primaryDeep)
        )
        Column(Modifier.weight(1f).padding(top = 10.dp, end = 4.dp)) {
            Text(
                stringResource(R.string.refund_ownership_label),
                fontSize = 12.5.sp,
                fontWeight = FontWeight.Medium,
                color = Brand.textPrimary
            )
            Spacer(Modifier.height(2.dp))
            Text(
                stringResource(R.string.refund_ownership_hint),
                fontSize = 11.sp,
                lineHeight = 15.sp,
                color = Brand.textTertiary
            )
        }
    }
}

@Composable
private fun ValidationCard(state: RefundAccountUiState) {
    val validation = state.validation ?: return
    val valid = validation.valid
    val message = if (valid) {
        stringResource(R.string.refund_valid_title)
    } else {
        validation.errors.values.firstOrNull() ?: stringResource(R.string.refund_invalid_title)
    }

    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(14.dp))
            .background(if (valid) Brand.successSoft else Brand.roseSoft)
            .padding(horizontal = 14.dp, vertical = 12.dp)
    ) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Icon(
                imageVector = if (valid) Icons.Filled.Check else Icons.Outlined.ErrorOutline,
                contentDescription = null,
                tint = if (valid) Brand.successDeep else Brand.danger,
                modifier = Modifier.size(17.dp)
            )
            Spacer(Modifier.width(7.dp))
            Text(
                message,
                fontSize = 12.sp,
                fontWeight = FontWeight.SemiBold,
                color = if (valid) Brand.successDeep else Brand.danger
            )
        }
        Spacer(Modifier.height(6.dp))
        Text(
            text = if (valid) {
                stringResource(R.string.refund_validation_note)
            } else {
                validation.note ?: stringResource(R.string.refund_validation_note)
            },
            fontSize = 11.sp,
            lineHeight = 16.sp,
            color = Brand.textSecondary
        )
    }
}

@Composable
private fun WarningCard(text: String) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(12.dp))
            .background(Brand.amberSoft)
            .padding(horizontal = 12.dp, vertical = 10.dp),
        verticalAlignment = Alignment.Top
    ) {
        Icon(Icons.Outlined.Info, null, tint = Brand.amberText, modifier = Modifier.size(15.dp))
        Spacer(Modifier.width(8.dp))
        Text(text, fontSize = 11.5.sp, lineHeight = 16.sp, color = Brand.amberText)
    }
}

@Composable
private fun InlineError(message: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Icon(Icons.Outlined.ErrorOutline, null, tint = Brand.danger, modifier = Modifier.size(15.dp))
        Spacer(Modifier.width(6.dp))
        Text(message, fontSize = 12.sp, lineHeight = 16.sp, color = Brand.danger)
    }
}

@Composable
private fun refundFieldColors() = TextFieldDefaults.colors(
    focusedContainerColor = Brand.card,
    unfocusedContainerColor = Brand.card,
    disabledContainerColor = Brand.card,
    focusedIndicatorColor = Brand.primary,
    unfocusedIndicatorColor = Brand.border,
    errorIndicatorColor = Brand.danger,
    focusedTextColor = Brand.textPrimary,
    unfocusedTextColor = Brand.textPrimary
)

// ─── Pemilih bank ────────────────────────────────────────────────────────────

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun BankPickerSheet(
    banks: List<BankDto>,
    selectedCode: String?,
    onSelect: (BankDto) -> Unit,
    onDismiss: () -> Unit
) {
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    var query by remember { mutableStateOf("") }

    val filtered = remember(banks, query) {
        val q = query.trim().lowercase()
        if (q.isEmpty()) banks else banks.filter {
            it.name.lowercase().contains(q) ||
                it.code.lowercase().contains(q) ||
                (it.shortName?.lowercase()?.contains(q) == true)
        }
    }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = Brand.card,
        dragHandle = { BottomSheetHandle() }
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .imePadding()
                .navigationBarsPadding()
                .padding(horizontal = 20.dp)
                .padding(bottom = 12.dp)
        ) {
            Text(
                stringResource(R.string.refund_bank_picker_title),
                fontSize = 17.sp,
                fontWeight = FontWeight.SemiBold,
                color = Brand.textPrimary
            )
            Spacer(Modifier.height(10.dp))

            OutlinedTextField(
                value = query,
                onValueChange = { query = it.take(40) },
                modifier = Modifier.fillMaxWidth(),
                placeholder = { Text(stringResource(R.string.refund_bank_search_hint), fontSize = 13.sp) },
                leadingIcon = {
                    Icon(Icons.Filled.Search, null, tint = Brand.textTertiary, modifier = Modifier.size(18.dp))
                },
                singleLine = true,
                shape = RoundedCornerShape(14.dp),
                textStyle = androidx.compose.ui.text.TextStyle(fontSize = 14.sp),
                colors = refundFieldColors()
            )

            Spacer(Modifier.height(8.dp))

            if (filtered.isEmpty()) {
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(vertical = 28.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Text(stringResource(R.string.refund_bank_empty), fontSize = 13.sp, color = Brand.textSecondary)
                }
            } else {
                LazyColumn(modifier = Modifier.heightIn(max = 430.dp)) {
                    val groups = filtered.groupBy { it.categoryLabel ?: it.category }
                    groups.forEach { (label, group) ->
                        item(key = "header-$label") {
                            Text(
                                text = label.uppercase(),
                                fontSize = 10.sp,
                                fontWeight = FontWeight.SemiBold,
                                letterSpacing = 0.8.sp,
                                color = Brand.textTertiary,
                                modifier = Modifier.padding(start = 4.dp, top = 12.dp, bottom = 4.dp)
                            )
                        }
                        items(group, key = { it.code }) { bank ->
                            BankRow(bank = bank, selected = bank.code == selectedCode) { onSelect(bank) }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun BankRow(bank: BankDto, selected: Boolean, onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(12.dp))
            .clickable(onClick = onClick)
            .padding(horizontal = 8.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        BankChip(bankName = bank.name, label = bank.shortName)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Text(
                text = bank.name,
                fontSize = 13.5.sp,
                fontWeight = if (selected) FontWeight.SemiBold else FontWeight.Normal,
                color = Brand.textPrimary,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
            Text(
                text = "${bank.lengthHint} · ${bank.categoryLabel ?: bank.category}",
                fontSize = 11.sp,
                color = Brand.textTertiary
            )
        }
        if (selected) {
            Icon(Icons.Filled.Check, null, tint = Brand.primary, modifier = Modifier.size(18.dp))
        }
    }
}

