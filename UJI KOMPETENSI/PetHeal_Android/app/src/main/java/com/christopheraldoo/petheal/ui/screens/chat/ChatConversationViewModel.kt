package com.christopheraldoo.petheal.ui.screens.chat

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.ChatConversation
import com.christopheraldoo.petheal.data.model.ChatMessage
import com.christopheraldoo.petheal.data.repository.ChatRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import javax.inject.Inject

data class ChatConversationUiState(
    val conversationId: Int? = null,
    val conversation: ChatConversation? = null,
    val messages: List<ChatMessage> = emptyList(),
    val isLoading: Boolean = true,
    val isSending: Boolean = false,
    val error: String? = null,
    val sendError: String? = null,
    /** True saat SSE tersambung; UI memakai ini untuk label halus. */
    val isLive: Boolean = false
)

@HiltViewModel
class ChatConversationViewModel @Inject constructor(
    private val repository: ChatRepository
) : ViewModel() {

    private val _state = MutableStateFlow(ChatConversationUiState())
    val state: StateFlow<ChatConversationUiState> = _state.asStateFlow()

    private var pollJob: Job? = null
    private var openedKey: String? = null
    private var lastId: Int = 0

    /**
     * Buka percakapan lama atau mulai baru dari booking.
     * Dipanggil ulang saat recomposition tetapi hanya dijalankan sekali per
     * kombinasi argumen.
     */
    fun open(
        conversationId: Int?,
        doctorId: Int? = null,
        petId: Int? = null,
        bookingId: Int? = null
    ) {
        val key = "${conversationId ?: 0}:${doctorId ?: 0}:${petId ?: 0}:${bookingId ?: 0}"
        if (openedKey == key) return
        openedKey = key

        pollJob?.cancel()
        lastId = 0
        _state.value = ChatConversationUiState()

        if (conversationId != null && conversationId > 0) {
            begin(conversationId)
        } else if (doctorId != null && petId != null) {
            viewModelScope.launch {
                when (val result = repository.startConversation(doctorId, petId, bookingId)) {
                    is Result.Success -> begin(result.data.id)
                    is Result.Error -> _state.update { it.copy(isLoading = false, error = result.message) }
                    Result.Loading -> Unit
                }
            }
        } else {
            _state.update { it.copy(isLoading = false, error = "Percakapan tidak ditemukan.") }
        }
    }

    private fun begin(conversationId: Int) {
        _state.update { it.copy(conversationId = conversationId, isLoading = true, error = null) }
        viewModelScope.launch {
            when (val result = repository.getMessages(conversationId)) {
                is Result.Success -> {
                    val data = result.data
                    lastId = data.lastId
                    _state.update {
                        it.copy(
                            conversation = data.conversation,
                            messages = data.messages.sortedBy { message -> message.id },
                            isLoading = false,
                            error = null
                        )
                    }
                    startPolling(conversationId)
                }
                is Result.Error -> _state.update {
                    it.copy(isLoading = false, error = result.message)
                }
                Result.Loading -> Unit
            }
        }
    }

    /**
     * Long-poll: server menahan request maksimal ~0,9 detik dan langsung
     * kembali saat ada pesan baru. Latensi terasa hampir langsung, tetapi
     * tidak ada koneksi yang menahan worker PHP selama 25 detik.
     */
    private fun startPolling(conversationId: Int) {
        pollJob?.cancel()
        pollJob = viewModelScope.launch {
            while (isActive) {
                when (val result = repository.pollMessages(conversationId, lastId)) {
                    is Result.Success -> {
                        _state.update { it.copy(isLive = true) }
                        result.data.messages.forEach(::appendMessage)
                        if (result.data.lastId > lastId) lastId = result.data.lastId

                        val readState = result.data.readState
                        if (readState != null) {
                            _state.update { current ->
                                val last = current.conversation?.lastMessage
                                if (last != null && last.id == readState.lastMessageId) {
                                    current.copy(
                                        conversation = current.conversation.copy(
                                            lastMessageRead = readState.read,
                                            peerReadAt = readState.peerReadAt
                                        )
                                    )
                                } else {
                                    current
                                }
                            }
                        }
                    }
                    is Result.Error -> {
                        _state.update { it.copy(isLive = false) }
                        delay(700)
                    }
                    Result.Loading -> Unit
                }
            }
        }
    }

    private fun appendMessage(message: ChatMessage) {
        _state.update { state ->
            if (state.messages.any { it.id == message.id }) {
                state
            } else {
                lastId = maxOf(lastId, message.id)
                state.copy(
                    messages = (state.messages + message).sortedBy { it.id },
                    conversation = state.conversation?.copy(lastMessage = message)
                )
            }
        }
    }

    fun sendMessage(body: String, onSuccess: () -> Unit, onError: (String) -> Unit) {
        val conversationId = _state.value.conversationId ?: return
        val text = body.trim()
        if (text.isEmpty() || _state.value.isSending) return

        // Hentikan long-poll yang sedang berjalan agar POST tidak mengantre
        // di belakang request yang memang menunggu pesan.
        val resumePolling = pollJob?.isActive == true
        pollJob?.cancel()

        viewModelScope.launch {
            _state.update { it.copy(isSending = true, sendError = null) }
            try {
                when (val result = repository.sendMessage(conversationId, text)) {
                    is Result.Success -> {
                        appendMessage(result.data)
                        _state.update { it.copy(isSending = false, sendError = null) }
                        onSuccess()
                    }
                    is Result.Error -> {
                        _state.update { it.copy(isSending = false, sendError = result.message) }
                        onError(result.message)
                    }
                    Result.Loading -> Unit
                }
            } finally {
                if (resumePolling) startPolling(conversationId)
            }
        }
    }

    fun retry() {
        val id = _state.value.conversationId ?: return
        begin(id)
    }

    /** Layar berhenti terlihat: jangan long-poll di background. */
    fun pausePolling() {
        pollJob?.cancel()
    }

    /** Layar terlihat lagi dan percakapan sudah siap. */
    fun resumePolling() {
        val id = _state.value.conversationId ?: return
        if (_state.value.isLoading || _state.value.isSending) return
        if (pollJob?.isActive != true) startPolling(id)
    }

    override fun onCleared() {
        pollJob?.cancel()
        super.onCleared()
    }
}
