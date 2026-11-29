package com.christopheraldoo.petheal.ui.screens.chat

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.christopheraldoo.petheal.data.model.ChatConversation
import com.christopheraldoo.petheal.data.repository.ChatRepository
import com.christopheraldoo.petheal.data.repository.Result
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

data class ChatListUiState(
    val isLoading: Boolean = true,
    val conversations: List<ChatConversation> = emptyList(),
    val error: String? = null
)

@HiltViewModel
class ChatListViewModel @Inject constructor(
    private val repository: ChatRepository
) : ViewModel() {

    private val _state = MutableStateFlow(ChatListUiState())
    val state: StateFlow<ChatListUiState> = _state.asStateFlow()

    fun load() {
        viewModelScope.launch {
            _state.value = _state.value.copy(isLoading = _state.value.conversations.isEmpty(), error = null)
            when (val result = repository.getConversations()) {
                is Result.Success -> _state.value = _state.value.copy(
                    isLoading = false,
                    conversations = result.data,
                    error = null
                )
                is Result.Error -> _state.value = _state.value.copy(
                    isLoading = false,
                    error = result.message
                )
                Result.Loading -> Unit
            }
        }
    }
}
