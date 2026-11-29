package com.christopheraldoo.petheal

import com.christopheraldoo.petheal.data.model.PaymentMethod
import com.christopheraldoo.petheal.ui.screens.payment.midtransCodesLabel
import com.christopheraldoo.petheal.ui.screens.payment.toMidtransCodes
import org.junit.Assert.assertEquals
import org.junit.Test

class MidtransMethodMapperTest {

    private fun method(name: String, type: String) =
        PaymentMethod(name = name, type = type, icon = name.lowercase())

    @Test
    fun qris_maps_to_single_documented_snap_code() {
        assertEquals(listOf("other_qris"), method("QRIS", "qris").toMidtransCodes())
        assertEquals("QRIS", midtransCodesLabel(method("QRIS", "qris").toMidtransCodes()))
    }

    @Test
    fun bank_and_wallet_methods_map_to_their_own_snap_channel() {
        assertEquals(listOf("bca_va"), method("Bank Transfer - BCA", "bank").toMidtransCodes())
        assertEquals(listOf("bri_va"), method("Bank Transfer - BRI", "bank").toMidtransCodes())
        assertEquals(listOf("echannel"), method("Bank Transfer - Mandiri", "bank").toMidtransCodes())
        assertEquals(listOf("gopay"), method("GoPay", "ewallet").toMidtransCodes())
        assertEquals(listOf("shopeepay"), method("ShopeePay", "ewallet").toMidtransCodes())
        assertEquals(listOf("dana"), method("Dana", "ewallet").toMidtransCodes())
        assertEquals(listOf("ovo"), method("OVO", "ewallet").toMidtransCodes())
    }
}
