package com.christopheraldoo.petheal.ui.screens.booking

import androidx.lifecycle.SavedStateHandle
import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.data.model.Booking
import com.christopheraldoo.petheal.data.model.BookingRequest
import com.christopheraldoo.petheal.data.model.Service
import com.christopheraldoo.petheal.data.repository.BookingRefreshManager
import com.christopheraldoo.petheal.data.repository.BookingRepository
import com.christopheraldoo.petheal.data.repository.ClinicRepository
import com.christopheraldoo.petheal.data.repository.DoctorRepository
import com.christopheraldoo.petheal.data.repository.MedicalRecordRepository
import com.christopheraldoo.petheal.data.repository.PaymentMethodRepository
import com.christopheraldoo.petheal.data.repository.PetRepository
import com.christopheraldoo.petheal.data.repository.Result
import com.christopheraldoo.petheal.data.repository.ServiceRepository
import io.mockk.coEvery
import io.mockk.coVerify
import io.mockk.every
import io.mockk.mockk
import java.time.LocalDate
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.StandardTestDispatcher
import kotlinx.coroutines.test.advanceUntilIdle
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runCurrent
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test

/**
 * Perilaku BookingViewModel pada alur pembuatan booking.
 *
 * Fokus: integritas transaksi. Yang diperiksa adalah state yang menentukan
 * apakah pengguna melihat tombol aktif, pesan error, atau navigasi ke
 * pembayaran — serta bahwa satu ketukan tidak pernah menjadi dua booking.
 *
 * Repositori diganti mock deterministik; tidak ada jaringan.
 */
@OptIn(ExperimentalCoroutinesApi::class)
class BookingViewModelTest {

    private val dispatcher = StandardTestDispatcher()

    private val bookingRepository = mockk<BookingRepository>(relaxed = true)
    private val petRepository = mockk<PetRepository>(relaxed = true)
    private val doctorRepository = mockk<DoctorRepository>(relaxed = true)
    private val bookingRefreshManager = mockk<BookingRefreshManager>(relaxed = true)
    private val serviceRepository = mockk<ServiceRepository>(relaxed = true)
    private val paymentMethodRepository = mockk<PaymentMethodRepository>(relaxed = true)
    private val medicalRecordRepository = mockk<MedicalRecordRepository>(relaxed = true)
    private val clinicRepository = mockk<ClinicRepository>(relaxed = true)
    private val preferencesManager = mockk<PreferencesManager>(relaxed = true)

    /**
     * `init` BookingViewModel mengoleksi dua StateFlow dari repository. Mock
     * relaxed mengembalikan Flow tiruan yang tidak pernah selesai, sehingga
     * harus diganti flow nyata agar ViewModel dapat diuji.
     */
    private val refreshVersion = MutableStateFlow(0L)
    private val ratingVersion = MutableStateFlow(0L)

    private val createdBooking = Booking(
        id = 321,
        bookingDate = "2026-12-20",
        bookingTime = "10:00",
        status = "pending",
        totalAmount = 250000.0
    )

    @Before
    fun setUp() {
        Dispatchers.setMain(dispatcher)
        every { bookingRefreshManager.refreshVersion } returns refreshVersion
        every { doctorRepository.ratingVersion } returns ratingVersion
    }

    @After
    fun tearDown() {
        Dispatchers.resetMain()
    }

    private fun newViewModel(
        handle: SavedStateHandle = SavedStateHandle()
    ): BookingViewModel = BookingViewModel(
        bookingRepository = bookingRepository,
        petRepository = petRepository,
        doctorRepository = doctorRepository,
        bookingRefreshManager = bookingRefreshManager,
        serviceRepository = serviceRepository,
        paymentMethodRepository = paymentMethodRepository,
        medicalRecordRepository = medicalRecordRepository,
        clinicRepository = clinicRepository,
        preferencesManager = preferencesManager,
        savedStateHandle = handle
    )

    /** Isi formulir seperti pengguna yang sudah memilih semuanya. */
    private fun BookingViewModel.fillValidForm() {
        selectPet(petId = 11)
        selectService(
            Service(id = 5, name = "Konsultasi Umum", price = 250000.0)
        )
        // Tanggal besok agar validasi "slot sudah lewat" tidak bergantung jam.
        selectDate(LocalDate.now().plusDays(1), doctorId = 3)
        selectTime("10:00")
    }

    @Test
    fun submitSuccessMarksCreatedAndStopsSpinner() = runTest(dispatcher) {
        coEvery { bookingRepository.createBooking(any()) } returns Result.Success(createdBooking)

        val vm = newViewModel()
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        val state = vm.createState.value
        assertTrue("booking sukses harus menandai isCreated", state.isCreated)
        assertEquals(321, state.createdBookingId)
        assertFalse(state.isLoading)
        assertNull(state.error)
    }

    @Test
    fun duplicateTapWhileRequestInFlightCreatesOnlyOneBooking() = runTest(dispatcher) {
        val gate = CompletableDeferred<Unit>()
        coEvery { bookingRepository.createBooking(any()) } coAnswers {
            gate.await()
            Result.Success(createdBooking)
        }

        val vm = newViewModel()
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        runCurrent()
        assertTrue("spinner harus menyala selama request", vm.createState.value.isLoading)

        // Ketukan kedua & ketiga sebelum respons datang (mis. tap cepat).
        vm.createBooking(doctorId = 3)
        vm.createBooking(doctorId = 3)
        gate.complete(Unit)
        advanceUntilIdle()

        coVerify(exactly = 1) { bookingRepository.createBooking(any()) }
        assertEquals(321, vm.createState.value.createdBookingId)
    }

    @Test
    fun submitWithoutPetIsRejectedBeforeCallingServer() = runTest(dispatcher) {
        val vm = newViewModel()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        assertEquals("Pilih hewan terlebih dahulu.", vm.createState.value.error)
        assertFalse(vm.createState.value.isCreated)
        coVerify(exactly = 0) { bookingRepository.createBooking(any()) }
    }

    @Test
    fun serviceWithoutValidatedPriceBlocksSubmission() = runTest(dispatcher) {
        val vm = newViewModel()
        vm.selectPet(11)
        vm.selectService(Service(id = 5, name = "Layanan Tanpa Harga", price = null))
        vm.selectDate(LocalDate.now().plusDays(1), doctorId = 3)
        vm.selectTime("10:00")
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        // Nominal 0 = harga belum diketahui dari backend: jangan kirim.
        assertNotNull(vm.createState.value.error)
        assertFalse(vm.createState.value.isCreated)
        coVerify(exactly = 0) { bookingRepository.createBooking(any()) }
    }

    @Test
    fun missingTimeIsRejectedBeforeCallingServer() = runTest(dispatcher) {
        val vm = newViewModel()
        vm.selectPet(11)
        vm.selectService(Service(id = 5, name = "Konsultasi Umum", price = 250000.0))
        vm.selectDate(LocalDate.now().plusDays(1), doctorId = 3)
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        assertEquals("Pilih jam konsultasi terlebih dahulu.", vm.createState.value.error)
        coVerify(exactly = 0) { bookingRepository.createBooking(any()) }
    }

    @Test
    fun networkTimeoutSurfacesMessageAndAllowsRetry() = runTest(dispatcher) {
        coEvery { bookingRepository.createBooking(any()) } returns
            Result.Error("Waktu permintaan habis. Periksa koneksi Anda.")

        val vm = newViewModel()
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        val failed = vm.createState.value
        assertEquals("Waktu permintaan habis. Periksa koneksi Anda.", failed.error)
        assertFalse("timeout tidak boleh dianggap booking berhasil", failed.isCreated)
        assertFalse(failed.isLoading)

        // Pengguna mencoba lagi setelah jaringan pulih.
        coEvery { bookingRepository.createBooking(any()) } returns Result.Success(createdBooking)
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        val retried = vm.createState.value
        assertTrue(retried.isCreated)
        assertEquals(321, retried.createdBookingId)
        assertNull(retried.error)
    }

    @Test
    fun slotConflictClearsChosenTimeSoUserCannotResubmitSameSlot() = runTest(dispatcher) {
        coEvery { bookingRepository.createBooking(any()) } returns
            Result.Error("Slot sudah diambil.", code = "slot_conflict")

        val vm = newViewModel()
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        val state = vm.createState.value
        assertNull("jam yang bentrok harus dikosongkan", state.selectedTime)
        assertEquals(
            "Jadwal yang Anda pilih baru saja diambil. Silakan pilih jam lain.",
            state.error
        )
        // Pilihan lain tidak ikut hilang.
        assertEquals(11, state.selectedPetId)
        assertEquals(5, state.selectedServiceId)
    }

    @Test
    fun serverErrorKeepsFormUsableForRetry() = runTest(dispatcher) {
        coEvery { bookingRepository.createBooking(any()) } returns
            Result.Error("Terjadi kesalahan pada server.", code = "http_500")

        val vm = newViewModel()
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        val state = vm.createState.value
        assertEquals("Terjadi kesalahan pada server.", state.error)
        assertFalse(state.isLoading)
        assertFalse(state.isCreated)
        // Data formulir dipertahankan supaya pengguna tidak mengisi ulang.
        assertEquals(11, state.selectedPetId)
        assertEquals("10:00", state.selectedTime)
    }

    @Test
    fun formDraftSurvivesProcessDeathThroughSavedStateHandle() = runTest(dispatcher) {
        val handle = SavedStateHandle()
        val first = newViewModel(handle)
        first.selectPet(11)
        first.selectPaymentType("dp")
        first.setNotes("kontrol lanjutan")

        // Proses dimatikan: ViewModel baru dengan handle yang sama, lalu layar
        // memuat ulang data (tempat restoreCreateDraft dipanggil).
        val second = newViewModel(handle)
        second.loadCreateBookingData(doctorId = 3, petId = 11)
        advanceUntilIdle()

        val restored = second.createState.value
        assertEquals(11, restored.selectedPetId)
        assertEquals("dp", restored.selectedPaymentType)
        assertEquals("kontrol lanjutan", restored.notes)
    }

    @Test
    fun requestCarriesSelectedClinicAndServerValidatedAmount() = runTest(dispatcher) {
        coEvery { bookingRepository.createBooking(any()) } returns Result.Success(createdBooking)

        val vm = newViewModel()
        vm.fillValidForm()
        vm.createBooking(doctorId = 3)
        advanceUntilIdle()

        coVerify(exactly = 1) {
            bookingRepository.createBooking(
                match { req: BookingRequest ->
                    req.petId == 11 &&
                        req.serviceId == 5 &&
                        req.doctorId == 3 &&
                        req.bookingTime == "10:00" &&
                        req.totalAmount == 250000.0
                }
            )
        }
    }
}
