package com.christopheraldoo.petheal.data.model

import com.google.gson.annotations.SerializedName

/**
 * Percakapan pemilik dengan dokter.
 *
 * `sender_role` berasal dari server (`owner` / `doctor`), bukan ditebak dari
 * nama atau id perangkat. Pesan selalu tersimpan di server agar riwayat tidak
 * hilang saat aplikasi dibersihkan.
 */
data class ChatDoctorRef(
    val id: Int? = null,
    val name: String? = null,
    val specialization: String? = null,
    @SerializedName("photo_url") val photoUrl: String? = null
)

data class ChatClinicRef(
    val id: Int? = null,
    val name: String? = null,
    val slug: String? = null
)

data class ChatPetRef(
    val id: Int? = null,
    val name: String? = null,
    val species: String? = null,
    @SerializedName("photo_url") val photoUrl: String? = null
)

data class ChatMessage(
    val id: Int = 0,
    @SerializedName("conversation_id") val conversationId: Int = 0,
    @SerializedName("sender_role") val senderRole: String = "owner",
    val body: String = "",
    @SerializedName("created_at") val createdAt: String? = null
)

data class ChatConversation(
    val id: Int = 0,
    val status: String? = null,
    @SerializedName("booking_id") val bookingId: Int? = null,
    val doctor: ChatDoctorRef? = null,
    val clinic: ChatClinicRef? = null,
    val pet: ChatPetRef? = null,
    @SerializedName("last_message") val lastMessage: ChatMessage? = null,
    @SerializedName("last_message_at") val lastMessageAt: String? = null,
    /** True bila pesan terakhir milik sendiri sudah dibaca lawan bicara. */
    @SerializedName("last_message_read") val lastMessageRead: Boolean = false,
    /** Waktu lawan bicara membaca pesan terakhir; null bila belum. */
    @SerializedName("peer_read_at") val peerReadAt: String? = null,
    @SerializedName("unread_count") val unreadCount: Int = 0
)

data class ChatConversationsResponse(
    val success: Boolean,
    val data: List<ChatConversation>? = null
)

data class ChatConversationResponse(
    val success: Boolean,
    val message: String? = null,
    val data: ChatConversation? = null
)

data class ChatMessagesData(
    val conversation: ChatConversation? = null,
    val messages: List<ChatMessage> = emptyList(),
    @SerializedName("last_id") val lastId: Int = 0
)

data class ChatMessagesResponse(
    val success: Boolean,
    val data: ChatMessagesData? = null
)

data class ChatMessageResponse(
    val success: Boolean,
    val message: String? = null,
    val data: ChatMessage? = null
)

data class ChatReadState(
    @SerializedName("last_message_id") val lastMessageId: Int = 0,
    @SerializedName("peer_last_read_message_id") val peerLastReadMessageId: Int = 0,
    @SerializedName("peer_read_at") val peerReadAt: String? = null,
    val read: Boolean = false
)

data class ChatPollData(
    val messages: List<ChatMessage> = emptyList(),
    @SerializedName("last_id") val lastId: Int = 0,
    @SerializedName("read_state") val readState: ChatReadState? = null
)

data class ChatPollResponse(
    val success: Boolean,
    val data: ChatPollData? = null
)

data class ChatStartRequest(
    @SerializedName("doctor_id") val doctorId: Int,
    @SerializedName("pet_id") val petId: Int,
    @SerializedName("booking_id") val bookingId: Int? = null
)

data class ChatSendRequest(val body: String)
