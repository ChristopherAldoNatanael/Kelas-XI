package com.christopheraldoo.petheal.ui.screens.auth

import com.christopheraldoo.petheal.data.local.PreferencesManager
import com.christopheraldoo.petheal.data.model.AuthData
import com.christopheraldoo.petheal.data.model.CaptchaChallenge
import com.christopheraldoo.petheal.data.model.CaptchaConfig
import com.christopheraldoo.petheal.data.model.User
import com.christopheraldoo.petheal.data.repository.AuthRepository
import com.christopheraldoo.petheal.data.repository.Result
import io.mockk.coEvery
import io.mockk.every
import io.mockk.mockk
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.flow.flowOf
import kotlinx.coroutines.test.StandardTestDispatcher
import kotlinx.coroutines.test.advanceUntilIdle
import kotlinx.coroutines.test.runCurrent
import kotlinx.coroutines.test.resetMain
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
 * Perilaku LoginViewModel yang penting bagi pengguna dan keamanan.
 *
 * Yang diuji adalah STATE yang dilihat layar (isSuccess, error, device lock),
 * bukan "apakah repository dipanggil" — pemanggilan hanya dipakai untuk
 * membuktikan request TIDAK dikirim saat verifikasi belum lengkap.
 */
@OptIn(ExperimentalCoroutinesApi::class)
class LoginViewModelTest {

    private val dispatcher = StandardTestDispatcher()
    private val authRepository = mockk<AuthRepository>(relaxed = true)
    private val preferencesManager = mockk<PreferencesManager>(relaxed = true)

    private val authData = AuthData(
        token = "token-uji",
        user = User(id = 7, name = "Rani", email = "rani@contoh.test", phone = "081234567890")
    )
    private val captchaConfig = CaptchaConfig(
        provider = "turnstile",
        siteKey = "site-key"
    )

    private fun newViewModel(): LoginViewModel {
        every { preferencesManager.authProvider } returns flowOf(null)
        coEvery { authRepository.fetchCaptchaConfig() } returns Result.Success(captchaConfig)
        // Default: tidak ada tantangan captcha, sehingga jalur login bersih.
        coEvery { authRepository.fetchCaptcha() } returns Result.Error("tidak ada captcha")
        return LoginViewModel(authRepository, preferencesManager)
    }

    @Before
    fun setUp() {
        Dispatchers.setMain(dispatcher)
    }

    @After
    fun tearDown() {
        Dispatchers.resetMain()
    }

    @Test
    fun loginSuccessMarksSessionReadyAndClearsLoading() = runTest(dispatcher) {
        coEvery {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        } returns Result.Success(authData)

        val vm = newViewModel()
        advanceUntilIdle()
        vm.loginWithEmailPassword("rani@contoh.test", "Rahasia123!")
        advanceUntilIdle()

        val state = vm.uiState.value
        assertTrue("login sukses harus menandai isSuccess", state.isSuccess)
        assertFalse(state.isLoading)
        assertFalse("akun dengan nomor telepon tidak perlu setup", state.needsPhone)
        assertNull(state.error)
    }

    @Test
    fun loginWithoutPhoneRequiresPhoneSetupInsteadOfSuccess() = runTest(dispatcher) {
        coEvery {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        } returns Result.Success(
            authData.copy(user = authData.user.copy(phone = null))
        )

        val vm = newViewModel()
        advanceUntilIdle()
        vm.loginWithEmailPassword("rani@contoh.test", "Rahasia123!")
        advanceUntilIdle()

        val state = vm.uiState.value
        assertTrue("akun tanpa nomor harus diarahkan ke setup nomor", state.needsPhone)
        assertFalse("jangan menandai sukses sebelum nomor diisi", state.isSuccess)
    }

    @Test
    fun wrongPasswordShowsServerMessageAndDoesNotOpenSession() = runTest(dispatcher) {
        coEvery {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        } returns Result.Error("Email atau kata sandi salah.")

        val vm = newViewModel()
        advanceUntilIdle()
        vm.loginWithEmailPassword("rani@contoh.test", "salah")
        advanceUntilIdle()

        val state = vm.uiState.value
        assertEquals("Email atau kata sandi salah.", state.error)
        assertFalse(state.isSuccess)
        assertFalse(state.isLoading)
    }

    @Test
    fun deviceLockCarriesCountdownAndBlocksFurtherAttempts() = runTest(dispatcher) {
        coEvery {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        } returns Result.Error(
            message = "Terlalu banyak percobaan.",
            code = "device_locked",
            retryAfterSeconds = 120
        )

        val vm = newViewModel()
        advanceUntilIdle()
        vm.loginWithEmailPassword("rani@contoh.test", "Rahasia123!")
        // runCurrent (bukan advanceUntilIdle) supaya hitung mundur virtual tidak
        // ikut habis — kita ingin memeriksa state tepat setelah respons server.
        runCurrent()

        val locked = vm.uiState.value
        assertTrue("kunci perangkat harus memuat sisa detik", (locked.deviceLockSeconds ?: 0) > 0)
        assertFalse(locked.isLoading)

        // Percobaan berikutnya saat masih terkunci TIDAK boleh menghubungi server.
        vm.loginWithEmailPassword("rani@contoh.test", "Rahasia123!")
        runCurrent()
        io.mockk.coVerify(exactly = 1) {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        }
        assertNotNull(vm.uiState.value.error)
    }

    @Test
    fun turnstileProviderWithoutTokenNeverSendsCredentials() = runTest(dispatcher) {
        val vm = newViewModel()
        // Override SETELAH VM dibuat: newViewModel memasang default "tidak ada
        // captcha", jadi urutan mock menentukan tantangan yang dilihat layar.
        coEvery { authRepository.fetchCaptcha() } returns Result.Success(
            CaptchaChallenge(captchaId = "c-1", prompt = "2 + 3 = ?")
        )
        vm.refreshCaptcha()
        advanceUntilIdle()
        // Token Cloudflare kosong: kredensial tidak boleh dikirim ke server.
        vm.loginWithEmailPassword("rani@contoh.test", "Rahasia123!", turnstileToken = null)
        advanceUntilIdle()

        assertNotNull("harus ada pesan agar verifikasi diselesaikan", vm.uiState.value.turnstileError)
        io.mockk.coVerify(exactly = 0) {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        }
    }

    @Test
    fun loadingIsClearedWhenRepositoryThrows() = runTest(dispatcher) {
        coEvery {
            authRepository.loginWithEmailPassword(any(), any(), any(), any(), any(), any(), any())
        } throws IllegalStateException("boom")

        val vm = newViewModel()
        advanceUntilIdle()
        // Exception yang tidak tertangkap repository tidak boleh membuat layar
        // berputar selamanya; ViewModel harus tetap memberi kesempatan ulang.
        runCatching { vm.loginWithEmailPassword("rani@contoh.test", "Rahasia123!") }
        advanceUntilIdle()

        assertFalse("spinner tidak boleh menyala permanen", vm.uiState.value.isLoading)
    }
}
