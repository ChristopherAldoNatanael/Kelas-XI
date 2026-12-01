package com.christopheraldoo.petheal.ui.screens.auth

import android.app.Activity
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.outlined.RadioButtonUnchecked
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusDirection
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.hilt.navigation.compose.hiltViewModel
import com.christopheraldoo.petheal.BuildConfig
import com.christopheraldoo.petheal.R
import com.christopheraldoo.petheal.ui.components.CaptchaField
import com.christopheraldoo.petheal.ui.components.TurnstileBox
import com.christopheraldoo.petheal.ui.components.Dimens
import com.christopheraldoo.petheal.ui.theme.OnBackground
import com.christopheraldoo.petheal.ui.theme.Outline
import com.christopheraldoo.petheal.ui.theme.PrimaryWash
import com.christopheraldoo.petheal.ui.theme.Secondary
import com.christopheraldoo.petheal.ui.theme.TextSecondary
import com.christopheraldoo.petheal.ui.util.collectAsStateLifecycleAware
import com.christopheraldoo.petheal.util.SecurityInputs
import com.christopheraldoo.petheal.util.canonicalPhoneInput
import com.christopheraldoo.petheal.ui.theme.Brand
import com.google.android.gms.auth.api.signin.GoogleSignIn
import com.google.android.gms.auth.api.signin.GoogleSignInOptions
import com.google.android.gms.common.api.ApiException
import com.google.firebase.auth.FirebaseAuth
import kotlinx.coroutines.launch
import kotlinx.coroutines.tasks.await

@Composable
fun RegisterScreen(
    onRegisterSuccess: () -> Unit,
    onNavigateBack: () -> Unit,
    onNavigateToCompleteSetup: () -> Unit = {},
    /** Daftar email = minta kode OTP dulu; akun dibuat di layar verifikasi. */
    onNavigateToOtpVerification: (String) -> Unit = {},
    /**
     * Akun Google yang belum punya nomor WhatsApp diarahkan ke sini sebelum
     * masuk Beranda (lihat [PhoneSetupScreen]).
     */
    onNavigateToPhoneSetup: () -> Unit = {},
    viewModel: RegisterViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsStateLifecycleAware()
    val bgColor = AuthBg
    val focusManager = LocalFocusManager.current
    val context = LocalContext.current

    var name by rememberSaveable { mutableStateOf("") }
    var email by rememberSaveable { mutableStateOf("") }
    var phone by rememberSaveable { mutableStateOf("") }
    var password by rememberSaveable { mutableStateOf("") }
    var confirmPassword by rememberSaveable { mutableStateOf("") }
    var captchaAnswer by rememberSaveable { mutableStateOf("" ) }
    // Pesan lokal saat pengguna menekan Daftar tanpa menjawab captcha: kolom
    // captcha berada di bawah formulir, jadi tombol yang mati tanpa penjelasan
    // membuat layar terasa rusak.
    var captchaHint by remember { mutableStateOf<String?>(null) }
    val registerScroll = rememberScrollState()
    val uiScope = rememberCoroutineScope()
    var passwordVisible by rememberSaveable { mutableStateOf(false) }
    var isGoogleSigningIn by rememberSaveable { mutableStateOf(false) }
    // MULTI-CLINIC DISCOVERY: tidak ada lagi pemilihan klinik di form daftar.
    // Akun pasien bersifat GLOBAL; klinik dipilih saat booking.
    val scope = rememberCoroutineScope()

    val googleSignInClient = remember {
        val gso = GoogleSignInOptions.Builder(GoogleSignInOptions.DEFAULT_SIGN_IN)
            .requestIdToken(BuildConfig.GOOGLE_CLIENT_ID)
            .requestEmail()
            .build()
        GoogleSignIn.getClient(context, gso)
    }

    val googleLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        isGoogleSigningIn = false
        if (result.resultCode == Activity.RESULT_OK) {
            val task = GoogleSignIn.getSignedInAccountFromIntent(result.data)
            try {
                val account = task.getResult(ApiException::class.java)
                googleSignInClient.signOut()
                account.idToken?.let { oauthToken ->
                    scope.launch {
                        try {
                            val firebaseAuth = FirebaseAuth.getInstance()
                            val credential = com.google.firebase.auth.GoogleAuthProvider.getCredential(oauthToken, null)
                            val authResult = firebaseAuth.signInWithCredential(credential).await()
                            val firebaseIdToken = authResult.user?.getIdToken(true)?.await()?.token
                            if (firebaseIdToken != null) {
                                viewModel.registerWithGoogleIdToken(
                                    firebaseIdToken,
                                    name.trim().ifBlank { account.displayName.orEmpty() },
                                    null,
                                    uiState.turnstileToken
                                )
                            } else {
                                viewModel.setError("Token Firebase tidak berhasil diambil")
                            }
                        } catch (e: Exception) {
                            viewModel.setError("Daftar dengan Google gagal: ${e.message}")
                        }
                    }
                } ?: viewModel.setError("Akun Google tidak mengembalikan ID token. Periksa konfigurasi Google Sign-In di Firebase.")
            } catch (e: ApiException) {
                viewModel.setError("Terjadi kendala saat daftar dengan Google (kode ${e.statusCode})")
            }
        }
    }

    val passwordsMatch = password == confirmPassword || confirmPassword.isEmpty()

    // Validasi yang sama dengan server (audit A2/A5/A6) — hanya menentukan
    // tombol bisa ditekan, tidak menggantikan pemeriksaan backend.
    val nameIssue = if (name.isBlank()) null else SecurityInputs.nameError(name)
    val emailIssue = if (email.isBlank()) null else SecurityInputs.emailError(email)
    val passwordIssue = if (password.isBlank()) null else SecurityInputs.passwordError(password)
    val passwordRules = SecurityInputs.passwordRules(password)
    val passwordStrength = SecurityInputs.passwordStrength(password)
    // Nomor dinormalkan ke bentuk 08… sebelum dikirim, jadi data pasien di sisi
    // admin selalu satu format dan tautan WhatsApp-nya tidak perlu ditebak.
    val normalizedPhone = canonicalPhoneInput(phone)
    val phoneIsValid = normalizedPhone != null

    LaunchedEffect(uiState.isSuccess) {
        if (uiState.isSuccess) {
            // Akun Google masuk tanpa nomor: tawarkan pengisian sekali dulu.
            if (uiState.needsPhone) onNavigateToPhoneSetup() else onRegisterSuccess()
        }
    }

    // Daftar email: kode OTP terkirim → lanjut ke layar verifikasi. Event
    // langsung dikonsumsi supaya kembali ke form tidak terlempar lagi ke OTP.
    LaunchedEffect(uiState.otpSentEmail) {
        val target = uiState.otpSentEmail ?: return@LaunchedEffect
        viewModel.consumeOtpSent()
        onNavigateToOtpVerification(target)
    }

    // PHASE 7: defensive — email register requires a slug, but a null
    // binding must never land silently on Home.
    LaunchedEffect(uiState.needsClinicSetup) {
        if (uiState.needsClinicSetup) onNavigateToCompleteSetup()
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(
                Brush.verticalGradient(
                    listOf(Color.White, PrimaryWash, bgColor)
                )
            )
    ) {
        Box(
            modifier = Modifier
                .size(240.dp)
                .offset(x = 220.dp, y = (-80).dp)
                .clip(RoundedCornerShape(90.dp))
                .background(AuthPrimary.copy(alpha = 0.12f))
        )
        Box(
            modifier = Modifier
                .size(170.dp)
                .offset(x = (-80).dp, y = 160.dp)
                .clip(RoundedCornerShape(64.dp))
                .background(Secondary.copy(alpha = 0.08f))
        )
        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(registerScroll)
                .statusBarsPadding()
                .imePadding()
                .navigationBarsPadding()
                .padding(horizontal = 20.dp)
                .padding(top = 20.dp, bottom = 28.dp)
        ) {

            // ── Top app bar ───────────────────────────────────────────
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(bottom = 32.dp, top = 8.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                IconButton(
                    onClick = onNavigateBack,
                    modifier = Modifier.size(48.dp)
                ) {
                    Icon(
                        Icons.Filled.ArrowBack,
                        contentDescription = "Kembali",
                        tint = OnBackground
                    )
                }
                Text(
                    text = "Daftar",
                    fontSize = 17.sp, fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                Box(modifier = Modifier.size(48.dp))
            }

            // ── Branding ──────────────────────────────────────────────
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(28.dp))
                    .background(
                        Brush.linearGradient(
                            listOf(Color.White, PrimaryWash)
                        )
                    )
                    .padding(horizontal = 24.dp, vertical = 28.dp)
                    .padding(bottom = 4.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Image(
                    painter = painterResource(id = R.drawable.logo_android),
                    contentDescription = "PetHeal logo",
                    contentScale = ContentScale.Crop,
                    modifier = Modifier
                        .size(76.dp)
                        .clip(RoundedCornerShape(22.dp))
                )
                Spacer(modifier = Modifier.height(16.dp))
                Text(
                    text = "Buat Akun",
                    fontSize = 25.sp, fontWeight = FontWeight.Bold,
                    color = OnBackground
                )
                Spacer(modifier = Modifier.height(6.dp))
                Text(
                    text = "Daftar sekali untuk mengatur hewan, konsultasi dokter, dan rekam medis dengan rapi.",
                    fontSize = 14.sp,
                    lineHeight = 20.sp,
                    color = TextSecondary,
                    textAlign = TextAlign.Center
                )
            }

            Spacer(modifier = Modifier.height(28.dp))

            // ── Full Name ─────────────────────────────────────────────
            AuthFieldLabel("Nama Lengkap")
            Spacer(modifier = Modifier.height(8.dp))
            AuthTextField(
                value = name,
                onValueChange = { name = it },
                placeholder = "Masukkan nama lengkap",
                leadingIcon = {
                    Icon(Icons.Filled.Person, null,
                        tint = AuthTextSecondary, modifier = Modifier.size(20.dp))
                },
                keyboardOptions = KeyboardOptions(
                    keyboardType = KeyboardType.Text, imeAction = ImeAction.Next),
                keyboardActions = KeyboardActions(
                    onNext = { focusManager.moveFocus(FocusDirection.Down) }),
            )

            // A1: aksi terkunci sampai verifikasi manusia selesai.
            val turnstileMode = uiState.captchaConfig.isTurnstile && !uiState.showNativeFallback
            val verificationDone = if (turnstileMode) {
                !uiState.turnstileToken.isNullOrBlank()
            } else {
                captchaAnswer.isNotBlank()
            }
            val googleVerificationDone = if (turnstileMode) {
                !uiState.turnstileToken.isNullOrBlank()
            } else {
                true
            }

            Spacer(modifier = Modifier.height(20.dp))

            // ── Email ─────────────────────────────────────────────────
            AuthFieldLabel("Alamat Email")
            Spacer(modifier = Modifier.height(8.dp))
            AuthTextField(
                value = email,
                onValueChange = { email = it },
                placeholder = "nama@email.com",
                leadingIcon = {
                    Icon(Icons.Filled.Email, null,
                        tint = AuthTextSecondary, modifier = Modifier.size(20.dp))
                },
                trailingIcon = if (email.contains("@") && email.contains(".")) {
                    { Icon(Icons.Filled.CheckCircle, null,
                        tint = AuthPrimary, modifier = Modifier.size(20.dp)) }
                } else null,
                keyboardOptions = KeyboardOptions(
                    keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
                keyboardActions = KeyboardActions(
                    onNext = { focusManager.moveFocus(FocusDirection.Down) }),
            )

            Spacer(modifier = Modifier.height(20.dp))

            // ── Nomor WhatsApp ─────────────────────────────────────────
            // Diminta di sini, bukan setelah akun jadi: nomor ini satu-satunya
            // jalan klinik menghubungi pasien saat jadwal berubah atau dana
            // harus dikembalikan.
            AuthFieldLabel("Nomor WhatsApp")
            Spacer(modifier = Modifier.height(8.dp))
            AuthTextField(
                value = phone,
                onValueChange = { phone = it },
                placeholder = "0812 3456 7890",
                leadingIcon = {
                    Icon(Icons.Filled.Phone, null,
                        tint = AuthTextSecondary, modifier = Modifier.size(20.dp))
                },
                trailingIcon = if (phoneIsValid) {
                    { Icon(Icons.Filled.CheckCircle, null,
                        tint = AuthPrimary, modifier = Modifier.size(20.dp)) }
                } else null,
                keyboardOptions = KeyboardOptions(
                    keyboardType = KeyboardType.Phone, imeAction = ImeAction.Next),
                keyboardActions = KeyboardActions(
                    onNext = { focusManager.moveFocus(FocusDirection.Down) }),
            )
            Spacer(modifier = Modifier.height(8.dp))
            Text(
                text = if (phone.isNotBlank() && !phoneIsValid)
                    "Nomor belum valid. Tulis nomor WhatsApp aktif, contoh 0812 3456 7890."
                else
                    "Nomor ini dipakai klinik untuk konfirmasi jadwal dan pengembalian dana, " +
                        "jadi pastikan nomornya terdaftar di WhatsApp.",
                fontSize = 12.sp,
                lineHeight = 17.sp,
                color = if (phone.isNotBlank() && !phoneIsValid) MaterialTheme.colorScheme.error
                        else AuthTextSecondary,
            )

            Spacer(modifier = Modifier.height(20.dp))

            // ── Password ──────────────────────────────────────────────
            AuthFieldLabel("Kata Sandi")
            Spacer(modifier = Modifier.height(8.dp))
            AuthTextField(
                value = password,
                onValueChange = { password = it },
                placeholder = "Minimal 8 karakter",
                leadingIcon = {
                    Icon(Icons.Filled.Lock, null,
                        tint = AuthTextSecondary, modifier = Modifier.size(20.dp))
                },
                trailingIcon = {
                    IconButton(
                        onClick = { passwordVisible = !passwordVisible },
                        modifier = Modifier.size(40.dp)
                    ) {
                        Icon(
                            imageVector = if (passwordVisible) Icons.Filled.Visibility
                                          else Icons.Filled.VisibilityOff,
                            contentDescription = if (passwordVisible) "Sembunyikan kata sandi" else "Tampilkan kata sandi",
                            tint = AuthTextSecondary, modifier = Modifier.size(20.dp)
                        )
                    }
                },
                visualTransformation = if (passwordVisible) VisualTransformation.None
                                       else PasswordVisualTransformation(),
                keyboardOptions = KeyboardOptions(
                    keyboardType = KeyboardType.Password, imeAction = ImeAction.Next),
                keyboardActions = KeyboardActions(
                    onNext = { focusManager.moveFocus(FocusDirection.Down) }),
            )

            Spacer(modifier = Modifier.height(20.dp))

            // ── Confirm Password ──────────────────────────────────────
            AuthFieldLabel("Konfirmasi Kata Sandi")
            Spacer(modifier = Modifier.height(8.dp))
            AuthTextField(
                value = confirmPassword,
                onValueChange = { confirmPassword = it },
                placeholder = "Masukkan ulang kata sandi",
                leadingIcon = {
                    Icon(Icons.Filled.Lock, null,
                        tint = AuthTextSecondary, modifier = Modifier.size(20.dp))
                },
                trailingIcon = if (confirmPassword.isNotEmpty()) {
                    {
                        Icon(
                            imageVector = if (passwordsMatch) Icons.Filled.CheckCircle
                                          else Icons.Filled.Cancel,
                            contentDescription = null,
                            tint = if (passwordsMatch) AuthPrimary else MaterialTheme.colorScheme.error,
                            modifier = Modifier.size(20.dp)
                        )
                    }
                } else null,
                visualTransformation = PasswordVisualTransformation(),
                keyboardOptions = KeyboardOptions(
                    keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                keyboardActions = KeyboardActions(onDone = { focusManager.clearFocus() }),
            )

            if (!passwordsMatch) {
                Spacer(modifier = Modifier.height(6.dp))
                Text(
                    "Konfirmasi kata sandi belum sama",
                    color = MaterialTheme.colorScheme.error,
                    fontSize = 12.sp,
                    modifier = Modifier.padding(start = 4.dp)
                )
            }

            if (nameIssue != null) {
                Spacer(modifier = Modifier.height(6.dp))
                Text(
                    nameIssue,
                    color = MaterialTheme.colorScheme.error,
                    fontSize = 12.sp,
                    modifier = Modifier.padding(start = 4.dp)
                )
            }

            if (emailIssue != null) {
                Spacer(modifier = Modifier.height(6.dp))
                Text(
                    emailIssue,
                    color = MaterialTheme.colorScheme.error,
                    fontSize = 12.sp,
                    modifier = Modifier.padding(start = 4.dp)
                )
            }

            if (password.isNotEmpty()) {
                Spacer(modifier = Modifier.height(12.dp))

                // Indikator kekuatan: memberi alasan, bukan sekadar "lemah".
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(4.dp)
                        .clip(RoundedCornerShape(50))
                        .background(Outline)
                ) {
                    Box(
                        modifier = Modifier
                            .fillMaxHeight()
                            .fillMaxWidth(passwordStrength)
                            .clip(RoundedCornerShape(50))
                            .background(
                                when {
                                    passwordStrength >= 0.85f -> AuthPrimary
                                    passwordStrength >= 0.55f -> Brand.amber
                                    else -> Brand.rose
                                }
                            )
                    )
                }

                Spacer(modifier = Modifier.height(8.dp))

                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    passwordRules.forEach { rule ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(
                                imageVector = if (rule.satisfied) Icons.Filled.CheckCircle
                                              else Icons.Outlined.RadioButtonUnchecked,
                                contentDescription = null,
                                tint = if (rule.satisfied) AuthPrimary else Outline,
                                modifier = Modifier.size(13.dp)
                            )
                            Spacer(modifier = Modifier.width(6.dp))
                            Text(
                                text = rule.label,
                                fontSize = 11.5.sp,
                                color = if (rule.satisfied) AuthTextSecondary else AuthTextSecondary
                            )
                        }
                    }
                }

                if (passwordIssue != null) {
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(
                        passwordIssue,
                        color = MaterialTheme.colorScheme.error,
                        fontSize = 12.sp,
                        modifier = Modifier.padding(start = 2.dp)
                    )
                }
            }

            Spacer(modifier = Modifier.height(20.dp))

            // ── Verifikasi keamanan (audit A1) ────────────────────────
            // ── Verifikasi manusia (audit A1) ──────────────────────
            // Provider Turnstile → widget Cloudflare. Provider native → soal
            // aritmetika. Fallback native tetap tersedia lewat tautan kecil di
            // bawah widget agar pendaftaran tidak pernah terkunci.
            if (uiState.captchaConfig.isTurnstile && !uiState.showNativeFallback) {
                TurnstileBox(
                    siteKey = uiState.captchaConfig.siteKey.orEmpty(),
                    token = uiState.turnstileToken,
                    onToken = viewModel::onTurnstileToken,
                    onError = viewModel::onTurnstileError,
                    enabled = !uiState.isLoading,
                    showFallbackAction = uiState.captchaConfig.nativeFallback,
                    onUseNativeFallback = viewModel::useNativeFallback
                )

                val turnstileIssue = uiState.turnstileError
                if (turnstileIssue != null) {
                    Spacer(Modifier.height(6.dp))
                    Text(
                        text = turnstileIssue,
                        fontSize = 12.sp,
                        color = MaterialTheme.colorScheme.error,
                        modifier = Modifier.padding(start = 2.dp)
                    )
                }
            } else {
                CaptchaField(
                    challenge = uiState.captcha,
                    value = captchaAnswer,
                    onValueChange = {
                        captchaAnswer = it
                        captchaHint = null
                    },
                    onRefresh = {
                        captchaAnswer = ""
                        captchaHint = null
                        viewModel.refreshCaptcha()
                    },
                    error = captchaHint ?: uiState.captchaError,
                    isRefreshing = uiState.isRefreshingCaptcha,
                    enabled = !uiState.isLoading
                )
            }

            Spacer(modifier = Modifier.height(24.dp))

            // ── Register button ───────────────────────────────────────
            // Tombol tetap bisa ditekan (tidak abu-abu) agar pengguna mendapat
            // arahan, bukan layar yang terlihat macet. Bila captcha belum
            // dijawab, layar menggulir ke kolom verifikasi.
            Button(
                onClick = {
                    focusManager.clearFocus()

                    val needsTurnstile = uiState.captchaConfig.isTurnstile
                        && !uiState.showNativeFallback
                        && uiState.turnstileToken.isNullOrBlank()

                    if (needsTurnstile) {
                        uiScope.launch { registerScroll.animateScrollTo(registerScroll.maxValue) }
                        return@Button
                    }

                    val needsCaptcha = !uiState.captchaConfig.isTurnstile && captchaAnswer.isBlank()
                    if (needsCaptcha) {
                        captchaHint = "Jawab soal verifikasi keamanan di bawah ini."
                        uiScope.launch { registerScroll.animateScrollTo(registerScroll.maxValue) }
                        return@Button
                    }

                    viewModel.requestOtp(
                        name = SecurityInputs.normalizeName(name),
                        email = SecurityInputs.normalizeEmail(email),
                        password = password,
                        phone = normalizedPhone,
                        captchaAnswer = captchaAnswer,
                        turnstileToken = uiState.turnstileToken
                    )
                },
                modifier = Modifier.fillMaxWidth().height(56.dp),
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(
                    containerColor = AuthPrimary, contentColor = Color.White),
                enabled = !uiState.isLoading && name.isNotBlank()
                        && email.isNotBlank() && phoneIsValid
                        && nameIssue == null && emailIssue == null && passwordIssue == null
                        && passwordsMatch && confirmPassword.isNotBlank()
                        && verificationDone,
                elevation = ButtonDefaults.buttonElevation(defaultElevation = 4.dp)
            ) {
                if (uiState.isLoading) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(22.dp),
                        color = Color.White, strokeWidth = 2.5.dp)
                } else {
                    Text(
                        text = stringResource(R.string.register_submit_otp),
                        fontSize = 16.sp,
                        fontWeight = FontWeight.Bold
                    )
                }
            }

            Spacer(modifier = Modifier.height(10.dp))

            Text(
                text = stringResource(R.string.register_otp_hint),
                fontSize = 12.sp,
                lineHeight = 17.sp,
                color = AuthTextSecondary,
                textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth()
            )

            Spacer(modifier = Modifier.height(24.dp))

            // ── Divider ───────────────────────────────────────────────
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically
            ) {
                Divider(
                    modifier = Modifier.weight(1f),
                    color = Outline
                )
                Text(
                    "  atau lanjutkan dengan  ",
                    fontSize = 11.sp, fontWeight = FontWeight.Medium,
                    color = AuthTextSecondary, letterSpacing = 0.5.sp
                )
                Divider(
                    modifier = Modifier.weight(1f),
                    color = Outline
                )
            }

            Spacer(modifier = Modifier.height(24.dp))

            // ── Google button ─────────────────────────────────────────
            OutlinedButton(
                onClick = {
                    if (isGoogleSigningIn || uiState.isLoading) return@OutlinedButton
                    viewModel.clearError()
                    isGoogleSigningIn = true
                    googleSignInClient.signOut().addOnCompleteListener {
                        googleLauncher.launch(googleSignInClient.signInIntent)
                    }
                },
                modifier = Modifier.fillMaxWidth().height(56.dp),
                shape = RoundedCornerShape(12.dp),
                border = BorderStroke(1.dp,
                    Outline),
                colors = ButtonDefaults.outlinedButtonColors(
                    containerColor = Color.White,
                    contentColor = OnBackground
                ),
                enabled = !uiState.isLoading && !isGoogleSigningIn && googleVerificationDone
            ) {
                if (isGoogleSigningIn) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(22.dp),
                        color = AuthPrimary,
                        strokeWidth = 2.5.dp
                    )
                } else {
                    GoogleLogoIcon()
                    Spacer(modifier = Modifier.width(12.dp))
                    Text("Lanjutkan dengan Google",
                        fontSize = 15.sp, fontWeight = FontWeight.SemiBold)
                }
            }

            // ── Error ─────────────────────────────────────────────────
            uiState.error?.let {
                Spacer(modifier = Modifier.height(16.dp))
                Text(it,
                    color = MaterialTheme.colorScheme.error,
                    fontSize = 13.sp, textAlign = TextAlign.Center,
                    modifier = Modifier.fillMaxWidth())
            }

            // ── Footer ────────────────────────────────────────────────
            Spacer(modifier = Modifier.height(40.dp))
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.Center,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text("Sudah punya akun? ",
                    fontSize = 13.sp,
                    color = TextSecondary)
                TextButton(
                    onClick = onNavigateBack,
                    contentPadding = PaddingValues(0.dp)
                ) {
                Text("Masuk",
                        fontSize = 13.sp, fontWeight = FontWeight.Bold,
                        color = AuthPrimary)
                }
            }
        }
    }
}
