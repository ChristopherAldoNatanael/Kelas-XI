package com.christopheraldoo.petheal.data.repository

import com.christopheraldoo.petheal.data.model.ChatConversation
import com.christopheraldoo.petheal.data.model.ChatMessage
import com.christopheraldoo.petheal.data.model.ChatMessagesData
import com.christopheraldoo.petheal.data.model.ChatPollData
import com.christopheraldoo.petheal.data.model.ChatSendRequest
import com.christopheraldoo.petheal.data.model.ChatStartRequest
import com.christopheraldoo.petheal.data.remote.ApiService
import com.google.gson.Gson
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Percakapan dokter.
 *
 * Klien memakai long-poll [pollMessages]: request pendek yang kembali segera
 * setelah ada pesan. SSE hanya dipertahankan di server sebagai jalur lama.
 */
@Singleton
class ChatRepository @Inject constructor(
    private val apiService: ApiService
) {
    private val gson = Gson()
    suspend fun getConversations(): Result<List<ChatConversation>> = try {
        val response = apiService.getChatConversations()
        val body = response.body()
        if (response.isSuccessful && body?.success == true) {
            Result.Success(body.data.orEmpty())
        } else {
            Result.Error("Percakapan belum dapat dimuat.")
        }
    } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
        Result.Error(e.message ?: "Tidak dapat terhubung ke server.")
    }

    suspend fun startConversation(
        doctorId: Int,
        petId: Int,
        bookingId: Int? = null
    ): Result<ChatConversation> = try {
        val response = apiService.startChatConversation(
            ChatStartRequest(doctorId = doctorId, petId = petId, bookingId = bookingId)
        )
        val body = response.body()
        if (response.isSuccessful && body?.success == true && body.data != null) {
            Result.Success(body.data)
        } else {
            Result.Error(body?.message ?: "Percakapan belum dapat dimulai.")
        }
    } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
        Result.Error(e.message ?: "Tidak dapat terhubung ke server.")
    }

    suspend fun getMessages(conversationId: Int, afterId: Int? = null): Result<ChatMessagesData> = try {
        val response = apiService.getChatMessages(conversationId, afterId)
        val body = response.body()
        if (response.isSuccessful && body?.success == true && body.data != null) {
            Result.Success(body.data)
        } else {
            Result.Error("Pesan belum dapat dimuat.")
        }
    } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
        Result.Error(e.message ?: "Tidak dapat terhubung ke server.")
    }

    suspend fun sendMessage(conversationId: Int, body: String): Result<ChatMessage> = try {
        val response = apiService.sendChatMessage(conversationId, ChatSendRequest(body.trim()))
        val payload = response.body()
        if (response.isSuccessful && payload?.success == true && payload.data != null) {
            Result.Success(payload.data)
        } else {
            Result.Error(payload?.message ?: "Pesan gagal dikirim.")
        }
    } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
        Result.Error(e.message ?: "Pesan gagal dikirim. Periksa koneksi.")
    }

    /**
     * Long-poll pesan baru. Server menahan request maksimal ~0,9 detik dan
     * langsung mengembalikan begitu ada pesan. Ini yang dipakai layar chat;
     * tidak menahan worker atau koneksi selama SSE.
     */
    suspend fun pollMessages(conversationId: Int, afterId: Int): Result<ChatPollData> = try {
        val response = apiService.pollChatMessages(conversationId, afterId)
        val body = response.body()
        if (response.isSuccessful && body?.success == true && body.data != null) {
            Result.Success(body.data)
        } else {
            Result.Error("Pesan belum dapat dimuat.")
        }
    } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) {
        Result.Error(e.message ?: "Tidak dapat terhubung ke server.")
    }


}
