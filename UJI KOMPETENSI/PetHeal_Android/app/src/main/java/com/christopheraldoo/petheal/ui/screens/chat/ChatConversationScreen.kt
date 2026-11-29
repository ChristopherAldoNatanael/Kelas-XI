package com.christopheraldoo.petheal.ui.screens.chat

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
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.ChatBubbleOutline
import androidx.compose.material.icons.filled.DoneAll
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Send
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.data.model.ChatMessage
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.Error
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware

/**
 * Ruang percakapan pemilik dengan dokter.
 *
 * Pesan baru datang lewat SSE dan langsung ditambahkan tanpa memuat ulang
 * layar. Bila stream terputus, layar tetap menampilkan pesan lama dan
 * menyambung ulang otomatis.
 */
@Composable
fun ChatConversationScreen(
    conversationId: Int?,
    doctorId: Int?,
    petId: Int?,
    bookingId: Int?,
    onNavigateBack: () -> Unit,
    viewModel: ChatConversationViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()
    val listState = rememberLazyListState()
    var input by remember { mutableStateOf("") }

    LaunchedEffect(conversationId, doctorId, petId, bookingId) {
        viewModel.open(conversationId, doctorId, petId, bookingId)
    }

    // Long-poll hanya saat layar terlihat; jangan memakai jaringan di background.
    val lifecycleOwner = LocalLifecycleOwner.current
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            when (event) {
                Lifecycle.Event.ON_START -> viewModel.resumePolling()
                Lifecycle.Event.ON_STOP -> viewModel.pausePolling()
                else -> Unit
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose {
            lifecycleOwner.lifecycle.removeObserver(observer)
            viewModel.pausePolling()
        }
    }

    LaunchedEffect(state.messages.size) {
        if (state.messages.isNotEmpty()) {
            listState.animateScrollToItem(state.messages.lastIndex)
        }
    }

    Column(
        Modifier.fillMaxSize().background(Brand.page).statusBarsPadding().imePadding()
    ) {
        Row(
            Modifier.fillMaxWidth().padding(start = 4.dp, end = 8.dp, top = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            IconButton(onClick = onNavigateBack) {
                Icon(Icons.Filled.ArrowBack, contentDescription = "Kembali", tint = OnBackground)
            }
            Column(Modifier.weight(1f)) {
                Text(
                    state.conversation?.doctor?.name ?: "Dokter",
                    fontSize = 16.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                Text(
                    listOfNotNull(
                        state.conversation?.pet?.name,
                        state.conversation?.clinic?.name
                    ).joinToString(" · ").ifBlank { "Memuat percakapan…" },
                    fontSize = 11.sp,
                    color = TextSecondary
                )
            }
            Row(
                verticalAlignment = Alignment.CenterVertically,
                modifier = Modifier.padding(end = 2.dp)
            ) {
                Box(
                    Modifier.size(7.dp).background(
                        if (state.isLive) Primary else TextSecondary.copy(alpha = 0.45f),
                        CircleShape
                    )
                )
                Spacer(Modifier.size(5.dp))
                Text(
                    if (state.isLive) "Langsung" else "Menyambung",
                    fontSize = 10.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = if (state.isLive) Primary else TextSecondary
                )
            }
            if (state.error != null) {
                IconButton(onClick = viewModel::retry) {
                    Icon(Icons.Filled.Refresh, contentDescription = "Muat ulang", tint = Primary)
                }
            }
        }

        when {
            state.isLoading -> Box(Modifier.weight(1f).fillMaxWidth(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Primary)
            }

            state.error != null && state.messages.isEmpty() -> ChatError(
                message = state.error.orEmpty(),
                onRetry = viewModel::retry,
                modifier = Modifier.weight(1f)
            )

            state.messages.isEmpty() -> Column(
                Modifier.weight(1f).fillMaxWidth().padding(horizontal = 32.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.Center
            ) {
                Box(
                    Modifier.size(60.dp).background(Primary.copy(alpha = 0.10f), RoundedCornerShape(20.dp)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(Icons.Filled.ChatBubbleOutline, contentDescription = null, tint = Primary, modifier = Modifier.size(28.dp))
                }
                Text(
                    "Mulai percakapan",
                    fontSize = 16.sp,
                    fontWeight = FontWeight.Bold,
                    color = OnBackground,
                    modifier = Modifier.padding(top = 14.dp)
                )
                Text(
                    "Tulis pertanyaan tentang kondisi atau perawatan hewan. Dokter akan membalas dari portal klinik.",
                    fontSize = 12.5.sp,
                    lineHeight = 19.sp,
                    color = TextSecondary,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(top = 6.dp)
                )
            }

            else -> LazyColumn(
                state = listState,
                modifier = Modifier.weight(1f).fillMaxWidth(),
                contentPadding = PaddingValues(horizontal = 16.dp, vertical = 14.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                items(state.messages, key = { it.id }) { message ->
                    MessageBubble(
                        message = message,
                        isLast = message.id == state.messages.lastOrNull()?.id,
                        readByPeer = state.conversation?.lastMessageRead == true,
                        readAt = state.conversation?.peerReadAt
                    )
                }
            }
        }

        if (state.sendError != null) {
            Text(
                state.sendError.orEmpty(),
                fontSize = 11.5.sp,
                color = Error,
                modifier = Modifier.padding(horizontal = 18.dp, vertical = 2.dp)
            )
        }

        Surface(
            color = Brand.card,
            shadowElevation = 8.dp,
            modifier = Modifier.fillMaxWidth()
        ) {
            Row(
                Modifier.navigationBarsPadding().padding(horizontal = 12.dp, vertical = 9.dp),
                verticalAlignment = Alignment.Bottom
            ) {
                OutlinedTextField(
                    value = input,
                    onValueChange = { input = it.take(2000) },
                    modifier = Modifier.weight(1f),
                    placeholder = { Text("Tulis pesan…", fontSize = 13.sp, color = TextSecondary) },
                    maxLines = 4,
                    shape = RoundedCornerShape(18.dp),
                    textStyle = androidx.compose.ui.text.TextStyle(fontSize = 14.sp),
                    colors = OutlinedTextFieldDefaults.colors(
                        focusedBorderColor = Primary,
                        unfocusedBorderColor = Brand.card.copy(alpha = 0f),
                        focusedContainerColor = Brand.page,
                        unfocusedContainerColor = Brand.page
                    )
                )
                Spacer(Modifier.size(8.dp))
                IconButton(
                    enabled = input.isNotBlank() && !state.isSending,
                    onClick = {
                        val text = input.trim()
                        if (text.isBlank()) return@IconButton
                        viewModel.sendMessage(
                            body = text,
                            onSuccess = { input = "" },
                            onError = { }
                        )
                    },
                    modifier = Modifier
                        .size(46.dp)
                        .background(
                            if (input.isNotBlank() && !state.isSending) Primary else Primary.copy(alpha = 0.30f),
                            CircleShape
                        )
                ) {
                    if (state.isSending) {
                        CircularProgressIndicator(
                            color = Color.White,
                            strokeWidth = 2.dp,
                            modifier = Modifier.size(20.dp)
                        )
                    } else {
                        Icon(Icons.Filled.Send, contentDescription = "Kirim pesan", tint = Color.White, modifier = Modifier.size(20.dp))
                    }
                }
            }
        }
    }
}

@Composable
private fun MessageBubble(
    message: ChatMessage,
    isLast: Boolean,
    readByPeer: Boolean,
    readAt: String?
) {
    val fromMe = message.senderRole == "owner"

    Row(
        Modifier.fillMaxWidth(),
        horizontalArrangement = if (fromMe) Arrangement.End else Arrangement.Start
    ) {
        Column(horizontalAlignment = if (fromMe) Alignment.End else Alignment.Start) {
            Surface(
                shape = RoundedCornerShape(
                    topStart = 16.dp,
                    topEnd = 16.dp,
                    bottomStart = if (fromMe) 16.dp else 4.dp,
                    bottomEnd = if (fromMe) 4.dp else 16.dp
                ),
                color = if (fromMe) Primary else Brand.card,
                shadowElevation = if (fromMe) 0.dp else 1.dp
            ) {
                Text(
                    message.body,
                    fontSize = 13.5.sp,
                    lineHeight = 20.sp,
                    color = if (fromMe) Color.White else OnBackground,
                    modifier = Modifier.padding(horizontal = 13.dp, vertical = 9.dp)
                )
            }
            Row(
                Modifier.padding(top = 3.dp, start = 3.dp, end = 3.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    chatMessageTime(message.createdAt),
                    fontSize = 9.5.sp,
                    color = TextSecondary
                )
                if (fromMe && isLast) {
                    Spacer(Modifier.size(4.dp))
                    Icon(
                        Icons.Filled.DoneAll,
                        contentDescription = null,
                        tint = if (readByPeer) Primary else TextSecondary,
                        modifier = Modifier.size(13.dp)
                    )
                    Spacer(Modifier.size(2.dp))
                    Text(
                        buildString {
                            append(if (readByPeer) "Dibaca" else "Terkirim")
                            readAt?.takeIf { readByPeer }?.let {
                                append(" · ${chatClockLabel(it)}")
                            }
                        },
                        fontSize = 9.5.sp,
                        fontWeight = if (readByPeer) FontWeight.SemiBold else FontWeight.Normal,
                        color = if (readByPeer) Primary else TextSecondary
                    )
                }
            }
        }
    }
}

@Composable
private fun ChatError(message: String, onRetry: () -> Unit, modifier: Modifier = Modifier) {
    Column(
        modifier.fillMaxWidth().padding(horizontal = 32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Text(message, fontSize = 13.sp, color = Error, textAlign = TextAlign.Center)
        OutlinedButton(onClick = onRetry, modifier = Modifier.padding(top = 14.dp)) { Text("Coba lagi") }
    }
}

private fun chatMessageTime(iso: String?): String {
    if (iso.isNullOrBlank()) return ""
    return runCatching {
        val time = java.time.OffsetDateTime.parse(iso)
        time.format(
            java.time.format.DateTimeFormatter.ofPattern(
                "HH:mm",
                java.util.Locale("id", "ID")
            )
        )
    }.getOrDefault("")
}
