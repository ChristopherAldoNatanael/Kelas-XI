package com.christopheraldoo.petheal.ui.screens.chat

import androidx.compose.foundation.background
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
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.ChatBubbleOutline
import androidx.compose.material.icons.filled.Done
import androidx.compose.material.icons.filled.DoneAll
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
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
import com.christopheraldoo.petheal.data.model.ChatConversation
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Primary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.util.ThumbnailImage
import java.time.OffsetDateTime
import java.time.format.DateTimeFormatter
import java.util.Locale

/**
 * Daftar percakapan pemilik dengan dokter.
 *
 * Bukan daftar chat sosial: setiap baris membawa nama hewan dan dokter agar
 * konteks medisnya jelas. Percakapan baru dimulai dari detail booking.
 */
@Composable
fun ChatListScreen(
    onNavigateBack: () -> Unit,
    onOpenConversation: (Int) -> Unit,
    viewModel: ChatListViewModel = hiltViewModel()
) {
    val state by viewModel.state.collectAsStateLifecycleAware()

    LaunchedEffect(Unit) { viewModel.load() }

    Column(Modifier.fillMaxSize().background(Brand.page).statusBarsPadding()) {
        Row(
            Modifier.fillMaxWidth().padding(start = 4.dp, end = 10.dp, top = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            IconButton(onClick = onNavigateBack) {
                Icon(Icons.Filled.ArrowBack, contentDescription = "Kembali", tint = OnBackground)
            }
            Column(Modifier.weight(1f)) {
                Text("Pesan dokter", fontSize = 19.sp, fontWeight = FontWeight.Bold, color = OnBackground)
                Text("Percakapan tersimpan di klinik", fontSize = 11.5.sp, color = TextSecondary)
            }
            IconButton(onClick = viewModel::load) {
                Icon(Icons.Filled.Refresh, contentDescription = "Muat ulang", tint = Primary)
            }
        }

        when {
            state.isLoading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = Primary)
            }

            state.error != null && state.conversations.isEmpty() -> ChatListEmpty(
                title = "Pesan belum bisa dimuat",
                message = state.error.orEmpty(),
                action = "Coba lagi",
                onAction = viewModel::load
            )

            state.conversations.isEmpty() -> ChatListEmpty(
                title = "Belum ada percakapan",
                message = "Buka detail booking lalu pilih Chat dokter untuk mulai bertanya tentang hewan Anda.",
                action = null,
                onAction = {}
            )

            else -> LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 28.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                items(state.conversations, key = { it.id }) { conversation ->
                    ChatConversationRow(conversation) { onOpenConversation(conversation.id) }
                }
            }
        }
    }
}

@Composable
private fun ChatConversationRow(conversation: ChatConversation, onClick: () -> Unit) {
    Surface(
        modifier = Modifier.fillMaxWidth().clickable(onClick = onClick),
        shape = RoundedCornerShape(18.dp),
        color = Brand.card,
        shadowElevation = 1.dp
    ) {
        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.Top) {
            Box(
                Modifier.size(46.dp).clip(RoundedCornerShape(15.dp)).background(Primary.copy(alpha = 0.10f)),
                contentAlignment = Alignment.Center
            ) {
                // Foto lawan bicara: dokter. Ini yang dikenali pemilik saat
                // membuka daftar pesan, bukan foto hewan.
                val photo = conversation.doctor?.photoUrl
                if (!photo.isNullOrBlank()) {
                    ThumbnailImage(model = photo, contentDescription = null, modifier = Modifier.fillMaxSize())
                } else {
                    Text(
                        conversation.doctor?.name?.trim()?.take(1)?.uppercase() ?: "D",
                        fontSize = 16.sp,
                        fontWeight = FontWeight.Bold,
                        color = Primary
                    )
                }
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        conversation.doctor?.name ?: "Dokter",
                        fontSize = 14.5.sp,
                        fontWeight = FontWeight.Bold,
                        color = OnBackground,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f)
                    )
                    conversation.lastMessageAt?.let {
                        Text(chatTimeLabel(it), fontSize = 10.sp, color = TextSecondary)
                    }
                }
                Text(
                    "${conversation.pet?.name ?: "Hewan"} · ${conversation.clinic?.name ?: "Klinik"}",
                    fontSize = 11.5.sp,
                    color = TextSecondary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.padding(top = 1.dp)
                )
                Row(Modifier.padding(top = 5.dp), verticalAlignment = Alignment.CenterVertically) {
                    Text(
                        conversation.lastMessage?.body ?: "Belum ada pesan",
                        fontSize = 12.sp,
                        color = if (conversation.unreadCount > 0) OnBackground else TextSecondary,
                        fontWeight = if (conversation.unreadCount > 0) FontWeight.SemiBold else FontWeight.Normal,
                        maxLines = 2,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f)
                    )
                    if (conversation.unreadCount > 0) {
                        Box(
                            Modifier
                                .padding(start = 8.dp)
                                .size(22.dp)
                                .clip(CircleShape)
                                .background(Primary),
                            contentAlignment = Alignment.Center
                        ) {
                            Text(
                                if (conversation.unreadCount > 9) "9+" else conversation.unreadCount.toString(),
                                fontSize = 9.5.sp,
                                fontWeight = FontWeight.Bold,
                                color = Color.White
                            )
                        }
                    }
                }

                val last = conversation.lastMessage
                if (last?.senderRole == "owner") {
                    Row(
                        Modifier.padding(top = 4.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(
                            if (conversation.lastMessageRead) Icons.Filled.DoneAll else Icons.Filled.Done,
                            contentDescription = null,
                            tint = if (conversation.lastMessageRead) Primary else TextSecondary,
                            modifier = Modifier.size(13.dp)
                        )
                        Spacer(Modifier.width(3.dp))
                        Text(
                            buildString {
                                append(if (conversation.lastMessageRead) "Dibaca" else "Terkirim")
                                conversation.peerReadAt
                                    ?.takeIf { conversation.lastMessageRead }
                                    ?.let { append(" · ${chatClockLabel(it)}") }
                            },
                            fontSize = 10.sp,
                            fontWeight = FontWeight.Medium,
                            color = if (conversation.lastMessageRead) Primary else TextSecondary
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun ChatListEmpty(
    title: String,
    message: String,
    action: String?,
    onAction: () -> Unit
) {
    Column(
        Modifier.fillMaxSize().padding(horizontal = 34.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Box(
            Modifier.size(64.dp).background(Primary.copy(alpha = 0.10f), RoundedCornerShape(22.dp)),
            contentAlignment = Alignment.Center
        ) {
            Icon(Icons.Filled.ChatBubbleOutline, contentDescription = null, tint = Primary, modifier = Modifier.size(30.dp))
        }
        Text(
            title,
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold,
            color = OnBackground,
            textAlign = TextAlign.Center,
            modifier = Modifier.padding(top = 16.dp)
        )
        Text(
            message,
            fontSize = 12.5.sp,
            lineHeight = 19.sp,
            color = TextSecondary,
            textAlign = TextAlign.Center,
            modifier = Modifier.padding(top = 8.dp)
        )
        if (action != null) {
            OutlinedButton(onClick = onAction, modifier = Modifier.padding(top = 16.dp)) { Text(action) }
        }
    }
}

/** Jam baca, mis. 20:15. Dipakai di tanda "Dibaca" chat list. */
internal fun chatClockLabel(iso: String?): String {
    if (iso.isNullOrBlank()) return ""
    return runCatching {
        OffsetDateTime.parse(iso).format(DateTimeFormatter.ofPattern("HH:mm", Locale("id", "ID")))
    }.getOrDefault("")
}

internal fun chatTimeLabel(iso: String?): String {
    if (iso.isNullOrBlank()) return ""
    return runCatching {
        val time = OffsetDateTime.parse(iso)
        val today = OffsetDateTime.now()
        if (time.toLocalDate() == today.toLocalDate()) {
            time.format(DateTimeFormatter.ofPattern("HH:mm", Locale("id", "ID")))
        } else {
            time.format(DateTimeFormatter.ofPattern("d MMM", Locale("id", "ID")))
        }
    }.getOrDefault(iso.take(10))
}
