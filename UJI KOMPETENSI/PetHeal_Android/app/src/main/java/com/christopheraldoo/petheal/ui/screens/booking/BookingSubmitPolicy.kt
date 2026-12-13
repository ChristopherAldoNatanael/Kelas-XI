package com.christopheraldoo.petheal.ui.screens.booking

/**
 * Satu-satunya aturan "boleh menekan Buat Booking?".
 *
 * Sebelumnya aturan ini ditulis dua kali dengan isi berbeda: tombol memakai
 * `canProceed` saja (sehingga masih bisa ditekan ketika permintaan sedang
 * berjalan), sedangkan ViewModel tidak memeriksa apa pun. Hasilnya dua
 * `POST /bookings` dapat terkirim dari dua ketukan cepat (audit FUN-01).
 *
 * Dengan satu objek murni, UI dan ViewModel memakai aturan yang sama dan
 * aturan itu dapat diuji unit test tanpa Android.
 */
object BookingSubmitPolicy {

    /** Tombol aktif hanya bila syarat terpenuhi dan tidak ada permintaan berjalan. */
    fun isButtonEnabled(
        canProceed: Boolean,
        isLoading: Boolean,
        isCreated: Boolean
    ): Boolean = canProceed && !isLoading && !isCreated

    /** ViewModel mengabaikan permintaan kedua selama masih berjalan/selesai. */
    fun shouldIgnoreSubmit(isLoading: Boolean, isCreated: Boolean): Boolean =
        isLoading || isCreated
}
