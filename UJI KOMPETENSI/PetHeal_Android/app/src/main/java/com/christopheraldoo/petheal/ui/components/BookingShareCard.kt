package com.christopheraldoo.petheal.ui.components

import android.content.ClipData
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Path
import android.graphics.RectF
import android.graphics.Typeface
import android.net.Uri
import android.text.TextPaint
import android.text.TextUtils
import androidx.core.content.FileProvider
import com.christopheraldoo.petheal.ui.theme.Brand
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import java.io.File
import java.io.FileOutputStream

/**
 * Data ringkas untuk kartu jadwal yang dibagikan.
 *
 * Sengaja berupa nilai siap-tampil (bukan model Booking) supaya renderer ini
 * tidak bergantung pada DTO API dan mudah diuji/dipakai layar lain.
 */
data class BookingShareData(
    val bookingId: Int?,
    val clinicName: String,
    val clinicAddress: String?,
    val doctorName: String,
    val doctorSpecialization: String?,
    val petName: String,
    val petSpecies: String?,
    val dateLabel: String,
    val timeLabel: String,
    val statusLabel: String,
    val statusColor: Int,
    val bookingCode: String
)

private const val SHARE_W = 1080
// Rasio potret ringkas (bukan 4:5 penuh) supaya tidak ada ruang kosong besar
// di bawah rincian saat dibagikan ke chat.
private const val SHARE_H = 1150
private const val CARD_LEFT = 56f
private const val CARD_RIGHT = SHARE_W - 56f
private const val CARD_TOP = 56f
private const val CARD_BOTTOM = SHARE_H - 56f
private const val HEADER_H = 360f
private const val CONTENT_LEFT = 104f
private const val CONTENT_RIGHT = SHARE_W - 104f
private const val CORNER = 40f

/**
 * Kartu jadwal kunjungan sebagai PNG.
 *
 * Dirender langsung di canvas (bukan screenshot UI) sehingga hasil bagikan
 * bersih: tanpa tombol aplikasi, tanpa status bar, dan ukurannya konsisten
 * di WhatsApp/Instagram. Gaya mengikuti bahasa visual PetHeal: hijau tua,
 * permukaan putih, satu aksen status, garis tipis.
 */
fun createBookingShareBitmap(data: BookingShareData): Bitmap {
    val bitmap = Bitmap.createBitmap(SHARE_W, SHARE_H, Bitmap.Config.ARGB_8888)
    val canvas = Canvas(bitmap)
    val primary = Brand.primary.toArgbInt()
    val primaryDeep = Brand.primaryDeep.toArgbInt()

    val pagePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = Brand.primaryWash.toArgbInt()
    }
    canvas.drawRect(0f, 0f, SHARE_W.toFloat(), SHARE_H.toFloat(), pagePaint)

    // Bayangan lembut satu lapis — cukup memberi kedalaman, tanpa efek berlebihan.
    val shadowPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = 0x14000000
    }
    canvas.drawRoundRect(
        RectF(CARD_LEFT, CARD_TOP + 14f, CARD_RIGHT, CARD_BOTTOM + 14f),
        CORNER + 8f,
        CORNER + 8f,
        shadowPaint
    )

    val cardPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0xFFFFFFFF.toInt() }
    canvas.drawRoundRect(
        RectF(CARD_LEFT, CARD_TOP, CARD_RIGHT, CARD_BOTTOM),
        CORNER,
        CORNER,
        cardPaint
    )

    drawHeader(canvas, data, primary, primaryDeep)
    drawBody(canvas, data)
    drawFooter(canvas)
    return bitmap
}

private fun drawHeader(canvas: Canvas, data: BookingShareData, primary: Int, primaryDeep: Int) {
    val headerRect = RectF(CARD_LEFT, CARD_TOP, CARD_RIGHT, CARD_TOP + HEADER_H)
    val headerPath = Path().apply {
        addRoundRect(
            headerRect,
            floatArrayOf(CORNER, CORNER, CORNER, CORNER, 0f, 0f, 0f, 0f),
            Path.Direction.CW
        )
    }
    canvas.drawPath(headerPath, Paint(Paint.ANTI_ALIAS_FLAG).apply { color = primary })

    // Ornamen lingkaran halus di kanan atas; satu-satunya elemen dekoratif.
    val ornament = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0x1AFFFFFF }
    canvas.drawCircle(SHARE_W - 120f, CARD_TOP - 40f, 210f, ornament)
    canvas.drawCircle(SHARE_W - 40f, CARD_TOP + 120f, 110f, ornament)

    val brandPaint = textPaint(44f, 0xFFFFFFFF.toInt(), Typeface.BOLD)
    canvas.drawText("PetHeal", CONTENT_LEFT, CARD_TOP + 84f, brandPaint)

    val eyebrow = textPaint(20f, 0xCCFFFFFF.toInt(), Typeface.BOLD).apply {
        letterSpacing = 0.18f
    }
    drawRightAligned(canvas, "JADWAL KUNJUNGAN", CONTENT_RIGHT, CARD_TOP + 80f, eyebrow)

    val datePaint = textPaint(52f, 0xFFFFFFFF.toInt(), Typeface.BOLD)
    canvas.drawText(data.dateLabel, CONTENT_LEFT, CARD_TOP + 196f, datePaint)

    val timePaint = textPaint(30f, 0xE6FFFFFF.toInt(), Typeface.NORMAL)
    canvas.drawText(data.timeLabel, CONTENT_LEFT, CARD_TOP + 250f, timePaint)

    // Chip status berada di baris waktu, bukan menimpa tanggal yang panjang.
    val chipPaint = textPaint(24f, 0xFFFFFFFF.toInt(), Typeface.BOLD)
    val chipTextWidth = chipPaint.measureText(data.statusLabel)
    val chipWidth = chipTextWidth + 56f
    val chipLeft = CONTENT_RIGHT - chipWidth
    val chipTop = CARD_TOP + 212f
    canvas.drawRoundRect(
        RectF(chipLeft, chipTop, CONTENT_RIGHT, chipTop + 56f),
        28f,
        28f,
        Paint(Paint.ANTI_ALIAS_FLAG).apply { color = data.statusColor }
    )
    canvas.drawText(
        data.statusLabel,
        chipLeft + 28f,
        chipTop + 38f,
        chipPaint
    )

    // Wordmark kecil "powered by" di dasar header agar konteks jelas.
    val footerBrand = textPaint(18f, 0x99FFFFFF.toInt(), Typeface.NORMAL)
    canvas.drawText(
        "Jadwal resmi dari aplikasi PetHeal",
        CONTENT_LEFT,
        CARD_TOP + HEADER_H - 28f,
        footerBrand
    )
}

private fun drawBody(canvas: Canvas, data: BookingShareData) {
    var y = CARD_TOP + HEADER_H + 96f
    val dark = OnBackground.toArgbInt()
    val secondary = TextSecondary.toArgbInt()

    val doctorPaint = textPaint(44f, dark, Typeface.BOLD)
    drawEllipsized(
        canvas,
        data.doctorName,
        doctorPaint,
        CONTENT_LEFT,
        y,
        CONTENT_RIGHT - CONTENT_LEFT
    )
    y += 42f

    val specialization = data.doctorSpecialization
        ?.takeIf { it.isNotBlank() }
        ?: "Dokter hewan"
    canvas.drawText(specialization, CONTENT_LEFT, y, textPaint(26f, secondary, Typeface.NORMAL))
    y += 48f

    canvas.drawLine(
        CONTENT_LEFT,
        y,
        CONTENT_RIGHT,
        y,
        Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0x1F000000 }
    )
    y += 58f

    val labelPaint = textPaint(22f, secondary, Typeface.NORMAL)
    val valuePaint = textPaint(28f, dark, Typeface.BOLD)

    val rows = listOf(
        "Klinik" to data.clinicName,
        "Alamat" to (data.clinicAddress?.takeIf { it.isNotBlank() } ?: "Alamat tidak tersedia"),
        "Hewan" to buildString {
            append(data.petName)
            data.petSpecies?.takeIf { it.isNotBlank() }?.let { append(" · ").append(it) }
        },
        "Kode booking" to data.bookingCode
    )

    rows.forEach { (label, value) ->
        canvas.drawText(label, CONTENT_LEFT, y, labelPaint)
        val valueX = CONTENT_LEFT + 260f
        val maxWidth = CONTENT_RIGHT - valueX
        drawEllipsized(canvas, value, valuePaint, valueX, y, maxWidth)
        y += 58f
    }
}

private fun drawFooter(canvas: Canvas) {
    val dividerY = CARD_BOTTOM - 150f
    canvas.drawLine(
        CONTENT_LEFT,
        dividerY,
        CONTENT_RIGHT,
        dividerY,
        Paint(Paint.ANTI_ALIAS_FLAG).apply { color = 0x1F000000 }
    )
    val hint = textPaint(22f, TextSecondary.toArgbInt(), Typeface.NORMAL)
    canvas.drawText(
        "Tunjukkan kartu ini saat tiba di klinik.",
        CONTENT_LEFT,
        dividerY + 52f,
        hint
    )
    val brand = textPaint(24f, Brand.primaryDeep.toArgbInt(), Typeface.BOLD)
    drawRightAligned(canvas, "petheal", CONTENT_RIGHT, dividerY + 52f, brand)
}

/**
 * Bagikan kartu sebagai gambar + teks pendukung.
 *
 * Gambar disimpan di cache dan dibuka lewat FileProvider — tidak ada izin
 * penyimpanan yang diminta dan file tidak tertinggal di galeri pengguna.
 */
fun shareBookingCard(context: Context, data: BookingShareData): Boolean {
    return try {
        val dir = File(context.cacheDir, "bookings").apply { mkdirs() }
        val file = File(dir, "petheal-jadwal-${data.bookingId ?: "booking"}.png")
        FileOutputStream(file).use { out ->
            if (!createBookingShareBitmap(data).compress(Bitmap.CompressFormat.PNG, 100, out)) {
                return false
            }
        }
        val uri: Uri = FileProvider.getUriForFile(
            context,
            "${context.packageName}.fileprovider",
            file
        )
        val intent = Intent(Intent.ACTION_SEND).apply {
            type = "image/png"
            putExtra(Intent.EXTRA_STREAM, uri)
            putExtra(Intent.EXTRA_TEXT, data.asShareText())
            clipData = ClipData.newRawUri("Jadwal PetHeal", uri)
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        }
        context.startActivity(Intent.createChooser(intent, "Bagikan jadwal"))
        true
    } catch (_: Exception) {
        false
    }
}

private fun BookingShareData.asShareText(): String = buildString {
    appendLine("Jadwal PetHeal")
    appendLine("$dateLabel · $timeLabel")
    appendLine("Dokter: $doctorName")
    appendLine("Klinik: $clinicName")
    appendLine("Hewan: $petName")
    append("Kode: $bookingCode")
}

private fun textPaint(size: Float, color: Int, style: Int): Paint =
    Paint(Paint.ANTI_ALIAS_FLAG).apply {
        textSize = size
        this.color = color
        typeface = Typeface.create("sans-serif", style)
    }

private fun drawRightAligned(canvas: Canvas, text: String, right: Float, y: Float, paint: Paint) {
    canvas.drawText(text, right - paint.measureText(text), y, paint)
}

private fun drawEllipsized(
    canvas: Canvas,
    text: String,
    paint: Paint,
    x: Float,
    y: Float,
    maxWidth: Float
) {
    val fitted = TextUtils.ellipsize(text, TextPaint(paint), maxWidth, TextUtils.TruncateAt.END)
    canvas.drawText(fitted.toString(), x, y, paint)
}

private fun androidx.compose.ui.graphics.Color.toArgbInt(): Int = android.graphics.Color.argb(
    (alpha * 255).toInt(),
    (red * 255).toInt(),
    (green * 255).toInt(),
    (blue * 255).toInt()
)
