package com.christopheraldoo.petheal.data.model

import com.google.gson.annotations.SerializedName

/**
 * Model untuk layar "Perangkat & Keamanan".
 *
 * Semua nilai berasal dari server (`/api/auth/devices` dan
 * `/api/auth/security-events`). Klien TIDAK menghitung sendiri perangkat mana
 * yang aktif — supaya daftar tidak pernah berbeda dari kondisi token nyata.
 */

data class AuthDeviceDto(
    val id: Int,
    val name: String,
    val platform: String,
    @SerializedName("app_version") val appVersion: String? = null,
    @SerializedName("ip_address") val ipAddress: String? = null,
    @SerializedName("last_seen_at") val lastSeenAt: String? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    @SerializedName("is_current") val isCurrent: Boolean = false,
    @SerializedName("is_trusted") val isTrusted: Boolean = false
)

data class SecurityEventDto(
    val id: Int,
    val type: String,
    val severity: String,
    val title: String,
    val description: String? = null,
    @SerializedName("device_name") val deviceName: String? = null,
    @SerializedName("ip_address") val ipAddress: String? = null,
    val read: Boolean = false,
    @SerializedName("created_at") val createdAt: String? = null
) {
    /** Severity tidak dikenal diperlakukan sebagai info (fail-safe tampilan). */
    val isWarning: Boolean get() = severity == "warning" || severity == "critical"
}

data class DeviceListData(
    val devices: List<AuthDeviceDto> = emptyList(),
    @SerializedName("current_device_id") val currentDeviceId: Int? = null,
    @SerializedName("unread_security_events") val unreadSecurityEvents: Int = 0
)

data class DevicesResponse(
    val success: Boolean,
    val data: DeviceListData? = null,
    val message: String? = null
)

data class DeviceResponse(
    val success: Boolean,
    val data: AuthDeviceDto? = null,
    val message: String? = null
)

data class DevicesPagination(
    @SerializedName("current_page") val currentPage: Int = 1,
    @SerializedName("last_page") val lastPage: Int = 1,
    @SerializedName("per_page") val perPage: Int = 20,
    val total: Int = 0
)

data class SecurityEventsMeta(
    val unread: Int = 0
)

data class SecurityEventsResponse(
    val success: Boolean,
    val data: List<SecurityEventDto> = emptyList(),
    val pagination: DevicesPagination? = null,
    val meta: SecurityEventsMeta? = null,
    val message: String? = null
)

data class RenameDeviceRequest(
    val name: String
)

data class MarkedReadData(
    val updated: Int = 0
)

data class MarkReadResponse(
    val success: Boolean,
    val data: MarkedReadData? = null,
    val message: String? = null
)
