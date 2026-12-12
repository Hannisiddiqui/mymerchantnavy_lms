(function () {
    'use strict';

    if (typeof window.uccPassCfg === 'undefined') {
        return;
    }

    var cfg = window.uccPassCfg;
    var overlay = null;
    var root = null;
    var autoTimer = null;
    var resendInterval = null;
    var rzpLoading = null;

    var state = {
        mode: 'pass', // 'pass' | 'form_gate'
        rule: null,
        targetForm: null,
        step: 'phone', // 'phone' | 'otp' | 'details' | 'pass' | 'already_paid'
        phone: '',
        challengeId: '',
        proofToken: '',
        betaCode: '',
        isLiveSms: false,
        student: { name: '', city: '', age: '', email: '' },
        skipDetails: false,
        leftAtPayment: false,
        lmsSsoUrl: cfg.lmsAppUrl + '/my-courses',
        paid: false,
        abandonedSent: false
    };

    function getEl(id) { return document.getElementById(id); }

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = s === null || s === undefined ? '' : String(s);
        return d.innerHTML;
    }

    function normalizeIndianPhone(raw) {
        var d = String(raw || '').replace(/\D+/g, '');
        if (d.length === 12 && d.indexOf('91') === 0) d = d.slice(2);
        else if (d.length === 11 && d.indexOf('0') === 0) d = d.slice(1);
        return d.slice(0, 10);
    }

    function isValidIndianPhone(digits) {
        if (!/^[6-9]\d{9}$/.test(digits)) return false;
        if (new Set(digits.split('')).size < 4) return false;
        if ('9876543210|0123456789|6789012345|7890123456'.indexOf(digits) !== -1) return false;
        return true;
    }

    function ajaxPost(action, data) {
        var fd = new FormData();
        fd.append('action', action);
        Object.keys(data || {}).forEach(function (k) {
            if (data[k] !== undefined && data[k] !== null) {
                fd.append(k, data[k]);
            }
        });
        return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) {
                return r.text().then(function (txt) {
                    try { return JSON.parse(txt); } catch (e) { throw new Error('Unexpected server response.'); }
                });
            });
    }

    function clearTimers() {
        if (autoTimer) { clearTimeout(autoTimer); autoTimer = null; }
        if (resendInterval) { clearInterval(resendInterval); resendInterval = null; }
    }

    function notifyAbandonedIfApplicable() {
        if (state.mode === 'pass' && state.step === 'pass' && !state.paid && !state.abandonedSent && state.phone && state.proofToken) {
            state.abandonedSent = true;
            var fd = new FormData();
            fd.append('action', 'ucc_hub_payment_abandoned');
            fd.append('phone', state.phone);
            fd.append('proof_token', state.proofToken);
            fd.append('rule_id', state.rule ? state.rule.id : '');
            fd.append('page_slug', cfg.pageSlug || '');
            if (navigator.sendBeacon) {
                navigator.sendBeacon(cfg.ajaxUrl, fd);
            } else {
                ajaxPost('ucc_hub_payment_abandoned', {
                    phone: state.phone,
                    proof_token: state.proofToken,
                    rule_id: state.rule ? state.rule.id : '',
                    page_slug: cfg.pageSlug || ''
                }).catch(function () {});
            }
        }
    }

    function closeModal() {
        clearTimers();
        notifyAbandonedIfApplicable();
        overlay = getEl('uccPassModalOverlay');
        if (overlay) {
            overlay.classList.remove('active');
            overlay.setAttribute('aria-hidden', 'true');
        }
    }

    function initDomRefs() {
        overlay = getEl('uccPassModalOverlay');
        root = getEl('uccPassRoot');
        var list = getEl('uccPassCitiesList');
        if (list && !list.dataset.filled && Array.isArray(cfg.cities)) {
            list.innerHTML = cfg.cities.map(function (c) {
                return '<option value="' + esc(c) + '">';
            }).join('');
            list.dataset.filled = '1';
        }
        if (overlay && !overlay.dataset.bound) {
            overlay.dataset.bound = '1';
            var closeBtn = overlay.querySelector('.ucc-pass-close');
            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) closeModal();
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && overlay.classList.contains('active')) closeModal();
            });
            window.addEventListener('pagehide', notifyAbandonedIfApplicable);
        }
    }

    function renderStepBar() {
        if (state.mode === 'form_gate') {
            return '<div class="ucc-pass-steps is-form-gate">' +
                '<div class="ucc-step-pill ' + (state.step === 'phone' ? 'active' : 'done') + '">1. Mobile Number</div>' +
                '<div class="ucc-step-pill ' + (state.step === 'otp' ? 'active' : '') + '">2. Verify OTP</div>' +
                '</div>';
        }
        var order = ['phone', 'otp', 'details', 'pass'];
        var labels = ['1. Mobile', '2. Verify OTP', '3. Details', '4. Pass'];
        var idx = order.indexOf(state.step);
        return '<div class="ucc-pass-steps">' + order.map(function (s, i) {
            var cls = (s === state.step) ? 'active' : ((i < idx || state.step === 'already_paid' || (state.skipDetails && s === 'details' && state.step === 'pass')) ? 'done' : '');
            return '<div class="ucc-step-pill ' + cls + '">' + labels[i] + '</div>';
        }).join('') + '</div>';
    }

    function showError(msg) {
        var box = root ? root.querySelector('.ucc-alert-err') : null;
        if (!box) return;
        if (!msg) { box.style.display = 'none'; box.textContent = ''; return; }
        box.textContent = msg;
        box.style.display = 'block';
    }

    function loadRazorpaySdk() {
        if (window.Razorpay) return Promise.resolve();
        if (rzpLoading) return rzpLoading;
        rzpLoading = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = 'https://checkout.razorpay.com/v1/checkout.js';
            s.onload = resolve;
            s.onerror = function () { reject(new Error('Could not load Razorpay Checkout.')); };
            document.head.appendChild(s);
        });
        return rzpLoading;
    }

    function render() {
        initDomRefs();
        if (!root) return;
        clearTimers();

        var courseTitle = (state.rule && state.rule.course_title) ? state.rule.course_title : 'Mobile Verification';
        var headerTitle = state.mode === 'form_gate' ? 'Verify Your Mobile Number' : courseTitle;
        var headerDesc = {
            phone: 'Enter your 10-digit WhatsApp/Mobile number to continue automatically.',
            otp: 'Enter the 6-digit OTP sent to +91 ' + state.phone + ' to create your LMS account.',
            details: 'Account verified! Enter your details below to unlock your pass.',
            pass: state.leftAtPayment ? 'Welcome back! Resume directly at payment without re-entering your details.' : 'Complete payment to activate your LMS course access immediately.',
            already_paid: 'You already own active access to this course in the LMS.'
        }[state.step] || '';

        var html = '<div class="ucc-pass-hero">' +
            '<div class="ucc-pass-badge-course">' + (cfg.isDraftMode ? 'BETA PREVIEW' : 'INSTANT ACCESS') + ' &bull; ' + esc(state.mode === 'pass' ? ('₹' + (state.rule ? state.rule.price : '')) : 'OTP GUARD') + '</div>' +
            '<h3 id="uccPassTitle">' + esc(headerTitle) + '</h3>' +
            '<p>' + esc(headerDesc) + '</p>' +
            renderStepBar() +
            '</div><div class="ucc-pass-body"><div class="ucc-alert-err" style="display:none"></div>';

        if (state.step === 'phone') {
            html +=
                '<div class="ucc-field-group">' +
                    '<label for="uccPassPhoneInput">Mobile Number (10 digits) <span style="color:#ef4444">*</span></label>' +
                    '<div class="ucc-phone-input-wrap">' +
                        '<span class="ucc-phone-prefix">+91</span>' +
                        '<input type="tel" id="uccPassPhoneInput" inputmode="numeric" maxlength="14" autocomplete="tel" placeholder="9876543210" value="' + esc(state.phone) + '">' +
                    '</div>' +
                '</div>' +
                '<div id="uccAutoTimerBox" class="ucc-auto-timer" style="display:none;">' +
                    '<span id="uccAutoTimerText">Valid number — going to OTP in 2s...</span>' +
                    '<div class="ucc-auto-bar"><div class="ucc-auto-bar-fill" id="uccAutoBarFill"></div></div>' +
                '</div>' +
                '<button type="button" id="uccBtnSendOtp" class="ucc-btn-primary">Continue &amp; Send OTP &rarr;</button>';
        } else if (state.step === 'otp') {
            html +=
                '<div class="ucc-alert-info" style="display:flex;justify-content:space-between;align-items:center;">' +
                    '<span>OTP sent to <strong>+91 ' + esc(state.phone) + '</strong></span>' +
                    '<button type="button" id="uccBtnChangePhone" class="ucc-btn-link">Change</button>' +
                '</div>';
            if (state.betaCode) {
                html += '<div class="ucc-beta-otp-box">' +
                    '<span>&#129514; Beta / Instant OTP: <strong>' + esc(state.betaCode) + '</strong></span>' +
                    '<button type="button" id="uccBtnFillBetaOtp" class="ucc-btn-secondary" style="padding:4px 10px;font-size:12px;">Fill OTP</button>' +
                    '</div>';
            }
            html +=
                '<div class="ucc-field-group">' +
                    '<label for="uccPassOtpInput">Enter 6-Digit OTP</label>' +
                    '<input type="text" id="uccPassOtpInput" class="ucc-input ucc-otp-input" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="••••••">' +
                '</div>' +
                '<button type="button" id="uccBtnVerifyOtp" class="ucc-btn-primary">Verify OTP &amp; Continue &rarr;</button>' +
                '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;">' +
                    '<button type="button" id="uccBtnResendOtp" class="ucc-btn-link" disabled>Resend OTP in <span id="uccResendSec">30</span>s</button>' +
                    '<span style="font-size:12px;color:#64748b;">Creates LMS account on verify</span>' +
                '</div>';
        } else if (state.step === 'details') {
            html +=
                '<div style="margin-bottom:14px;">' +
                    '<span class="ucc-verified-chip">&#10003; Mobile Verified &amp; LMS Account Linked (+91 ' + esc(state.phone) + ')</span>' +
                '</div>' +
                '<div class="ucc-field-row">' +
                    '<div class="ucc-field-group">' +
                        '<label for="uccDetName">Full Name <span style="color:#ef4444">*</span></label>' +
                        '<input type="text" id="uccDetName" class="ucc-input" autocomplete="name" placeholder="Rahul Sharma" value="' + esc(state.student.name) + '">' +
                    '</div>' +
                    '<div class="ucc-field-group">' +
                        '<label for="uccDetAge">Age (Years) <span style="color:#ef4444">*</span></label>' +
                        '<input type="number" id="uccDetAge" class="ucc-input" min="14" max="45" placeholder="18" value="' + esc(state.student.age) + '">' +
                    '</div>' +
                '</div>' +
                '<div class="ucc-field-group">' +
                    '<label for="uccDetCity">City / State <span style="color:#ef4444">*</span></label>' +
                    '<input type="text" id="uccDetCity" class="ucc-input" list="uccPassCitiesList" placeholder="Mumbai, Maharashtra" value="' + esc(state.student.city) + '">' +
                '</div>';
            var reqEmail = !state.rule || state.rule.require_email;
            html +=
                '<div class="ucc-field-group">' +
                    '<label for="uccDetEmail">Email Address ' + (reqEmail ? '<span style="color:#ef4444">*</span>' : '(Optional)') + '</label>' +
                    '<input type="email" id="uccDetEmail" class="ucc-input" autocomplete="email" placeholder="student@example.com" value="' + esc(state.student.email) + '">' +
                '</div>' +
                '<button type="button" id="uccBtnSaveDetails" class="ucc-btn-primary">Save Details &amp; View Razorpay Pass &rarr;</button>';
        } else if (state.step === 'pass') {
            html +=
                (state.skipDetails ? '<div class="ucc-alert-info">&#10003; <strong>Welcome back, ' + esc(state.student.name) + '!</strong> We found your saved details from <strong>' + esc(state.student.city) + '</strong>' + (state.leftAtPayment ? ' and restored your unfinished checkout step.' : '.') + ' <button type="button" id="uccBtnEditDetails" class="ucc-btn-link">Edit Details</button></div>' : '') +
                '<div class="ucc-pass-summary-card">' +
                    '<div class="ucc-pass-price-row">' +
                        '<div>' +
                            '<div style="font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;">Selected Pass</div>' +
                            '<div style="font-size:17px;font-weight:800;color:#0b1e3d;">' + esc(state.rule.course_title) + '</div>' +
                        '</div>' +
                        '<div class="ucc-pass-price-val">&#8377;' + esc(Number(state.rule.price || 0).toLocaleString('en-IN')) + '</div>' +
                    '</div>' +
                    '<div style="font-size:13px;color:#334155;line-height:1.5;">' +
                        '<strong>Student:</strong> ' + esc(state.student.name) + (state.student.age ? ' (' + esc(state.student.age) + ' yrs)' : '') + '<br>' +
                        '<strong>Contact:</strong> +91 ' + esc(state.phone) + (state.student.email ? ' &bull; ' + esc(state.student.email) : '') + '<br>' +
                        '<strong>City:</strong> ' + esc(state.student.city) +
                    '</div>' +
                '</div>';

            var pMode = state.rule.payment_mode || 'both';
            var extUrl = (state.rule.external_payment_url || '').trim();
            if ((pMode === 'razorpay_checkout' || pMode === 'both') && state.rule.rzp_ready) {
                html += '<button type="button" id="uccBtnPayRzp" class="ucc-btn-primary ucc-btn-gold" style="margin-bottom:10px;">Pay &#8377;' + esc(Number(state.rule.price || 0).toLocaleString('en-IN')) + ' Instantly via Razorpay &rarr;</button>';
            }
            if ((pMode === 'external_link' || pMode === 'both') && extUrl) {
                html += '<a href="' + esc(buildPrefilledUrl(extUrl)) + '" id="uccBtnPayExt" target="_blank" rel="noopener noreferrer" class="ucc-btn-primary" style="margin-bottom:8px;">Open Razorpay Pass Payment Page &rarr;</a>';
            }
            if ((!state.rule.rzp_ready && !extUrl)) {
                html += '<div class="ucc-alert-err" style="display:block;">Please configure Razorpay API Keys or paste a Razorpay Pass URL for this page in MMN Unified Hub settings.</div>';
            }
            html += '<div id="uccPayStatusHint" style="text-align:center;font-size:12px;color:#64748b;margin-top:8px;">100% Secure Razorpay Checkout &bull; Instant LMS Activation</div>';
        } else if (state.step === 'already_paid') {
            html +=
                '<div style="text-align:center;padding:12px 4px;">' +
                    '<div style="width:58px;height:58px;border-radius:50%;background:#dcfce7;color:#15803d;font-size:28px;font-weight:800;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">&#10003;</div>' +
                    '<h4 style="margin:0 0 8px;font-size:18px;font-weight:800;color:#0b1e3d;">Pass Already Active!</h4>' +
                    '<p style="margin:0 0 18px;font-size:14px;color:#475569;">Welcome back, ' + esc(state.student.name || state.phone) + '. Your mobile number already has active access to this course.</p>' +
                    '<a href="' + esc(state.lmsSsoUrl) + '" class="ucc-btn-primary">Open Course in LMS &rarr;</a>' +
                '</div>';
        }

        html += '</div>';
        root.innerHTML = html;
        bindStepEvents();
    }

    function buildPrefilledUrl(baseUrl) {
        try {
            var u = new URL(baseUrl, window.location.origin);
            if (state.student.name) u.searchParams.set('full_name', state.student.name);
            if (state.student.email) u.searchParams.set('email', state.student.email);
            if (state.phone) u.searchParams.set('phone', state.phone);
            return u.toString();
        } catch (e) {
            return baseUrl;
        }
    }

    function bindStepEvents() {
        if (state.step === 'phone') {
            var input = getEl('uccPassPhoneInput');
            var btn = getEl('uccBtnSendOtp');
            var timerBox = getEl('uccAutoTimerBox');
            var barFill = getEl('uccAutoBarFill');

            function triggerSendOtp() {
                clearTimers();
                showError('');
                var clean = normalizeIndianPhone(input.value);
                if (!isValidIndianPhone(clean)) {
                    showError('Please enter a valid 10-digit Indian mobile number (starting with 6, 7, 8, or 9).');
                    return;
                }
                state.phone = clean;
                btn.disabled = true;
                btn.textContent = 'Sending OTP...';
                if (timerBox) timerBox.style.display = 'none';

                ajaxPost('ucc_hub_send_otp', { phone: clean }).then(function (res) {
                    btn.disabled = false;
                    btn.textContent = 'Continue & Send OTP →';
                    if (!res || !res.success) {
                        showError((res && res.data && res.data.message) || 'Could not send OTP.');
                        return;
                    }
                    state.challengeId = res.data.challenge_id || '';
                    state.betaCode = res.data.beta_code || '';
                    state.isLiveSms = !!res.data.is_live_sms;
                    state.step = 'otp';
                    render();
                }).catch(function (err) {
                    btn.disabled = false;
                    btn.textContent = 'Continue & Send OTP →';
                    showError(err.message || 'Network error while sending OTP.');
                });
            }

            if (input) {
                input.focus();
                var scheduleCheck = function () {
                    clearTimers();
                    showError('');
                    var clean = normalizeIndianPhone(input.value);
                    if (input.value !== clean && /^\d+$/.test(input.value)) {
                        input.value = clean;
                    }
                    if (clean.length === 10) {
                        if (!isValidIndianPhone(clean)) {
                            if (timerBox) timerBox.style.display = 'none';
                            showError('This does not appear to be a real Indian mobile number.');
                            return;
                        }
                        var waitMs = cfg.autoAdvanceMs || 2000;
                        if (timerBox && barFill) {
                            timerBox.style.display = 'block';
                            barFill.style.transition = 'none';
                            barFill.style.width = '0%';
                            void barFill.offsetWidth;
                            barFill.style.transition = 'width ' + waitMs + 'ms linear';
                            barFill.style.width = '100%';
                        }
                        autoTimer = setTimeout(triggerSendOtp, waitMs);
                    } else if (timerBox) {
                        timerBox.style.display = 'none';
                    }
                };
                input.addEventListener('input', scheduleCheck);
                if (input.value.length === 10) scheduleCheck();
            }
            if (btn) btn.addEventListener('click', triggerSendOtp);
        }

        if (state.step === 'otp') {
            var otpIn = getEl('uccPassOtpInput');
            var verifyBtn = getEl('uccBtnVerifyOtp');
            var resendBtn = getEl('uccBtnResendOtp');
            var secEl = getEl('uccResendSec');
            var changeBtn = getEl('uccBtnChangePhone');
            var fillBtn = getEl('uccBtnFillBetaOtp');

            var secs = 30;
            resendInterval = setInterval(function () {
                secs--;
                if (secEl) secEl.textContent = String(Math.max(0, secs));
                if (secs <= 0 && resendBtn) {
                    clearInterval(resendInterval);
                    resendBtn.disabled = false;
                    resendBtn.textContent = 'Resend OTP';
                }
            }, 1000);

            function doVerify() {
                showError('');
                var code = String(otpIn ? otpIn.value : '').replace(/\D+/g, '').slice(0, 6);
                if (code.length !== 6) {
                    showError('Please enter the 6-digit OTP code.');
                    return;
                }
                verifyBtn.disabled = true;
                verifyBtn.textContent = 'Verifying & Checking LMS...';

                ajaxPost('ucc_hub_verify_otp', {
                    phone: state.phone,
                    code: code,
                    challenge_id: state.challengeId,
                    page_id: cfg.pageId || 0,
                    page_slug: cfg.pageSlug || '',
                    page_title: cfg.pageTitle || '',
                    rule_id: state.rule ? state.rule.id : ''
                }).then(function (res) {
                    verifyBtn.disabled = false;
                    verifyBtn.textContent = 'Verify OTP & Continue →';
                    if (!res || !res.success) {
                        showError((res && res.data && res.data.message) || 'Invalid OTP code.');
                        return;
                    }
                    state.proofToken = res.data.proof_token || '';
                    if (res.data.student) {
                        state.student = Object.assign({}, state.student, res.data.student);
                    }
                    state.skipDetails = !!res.data.skip_details;
                    state.leftAtPayment = !!res.data.left_at_payment;
                    state.lmsSsoUrl = res.data.lms_sso_url || state.lmsSsoUrl;

                    if (state.mode === 'form_gate') {
                        completeFormGate(res.data);
                        return;
                    }

                    if (res.data.already_paid) {
                        state.step = 'already_paid';
                    } else if (res.data.skip_details) {
                        state.step = 'pass';
                        markPaymentInitiated();
                    } else {
                        state.step = 'details';
                    }
                    render();
                }).catch(function (err) {
                    verifyBtn.disabled = false;
                    verifyBtn.textContent = 'Verify OTP & Continue →';
                    showError(err.message || 'Verification failed.');
                });
            }

            if (otpIn) {
                otpIn.focus();
                otpIn.addEventListener('input', function () {
                    otpIn.value = otpIn.value.replace(/\D+/g, '').slice(0, 6);
                    if (otpIn.value.length === 6) doVerify();
                });
            }
            if (verifyBtn) verifyBtn.addEventListener('click', doVerify);
            if (changeBtn) changeBtn.addEventListener('click', function () { state.step = 'phone'; render(); });
            if (fillBtn && state.betaCode) {
                fillBtn.addEventListener('click', function () {
                    if (otpIn) { otpIn.value = state.betaCode; doVerify(); }
                });
            }
            if (resendBtn) {
                resendBtn.addEventListener('click', function () {
                    if (resendBtn.disabled) return;
                    showError('');
                    resendBtn.disabled = true;
                    ajaxPost('ucc_hub_send_otp', { phone: state.phone }).then(function (res) {
                        if (res && res.success) {
                            state.challengeId = res.data.challenge_id || state.challengeId;
                            state.betaCode = res.data.beta_code || state.betaCode;
                            render();
                        } else {
                            showError((res && res.data && res.data.message) || 'Could not resend OTP.');
                        }
                    });
                });
            }
        }

        if (state.step === 'details') {
            var saveBtn = getEl('uccBtnSaveDetails');
            if (saveBtn) {
                saveBtn.addEventListener('click', function () {
                    showError('');
                    var name = (getEl('uccDetName').value || '').trim();
                    var age = parseInt(getEl('uccDetAge').value || '0', 10);
                    var city = (getEl('uccDetCity').value || '').trim();
                    var email = (getEl('uccDetEmail').value || '').trim();

                    if (name.length < 3) { showError('Please enter your full name.'); return; }
                    if (!age || age < 14 || age > 45) { showError('Please enter a valid age between 14 and 45.'); return; }
                    if (city.length < 2) { showError('Please enter your City / State.'); return; }
                    if (state.rule && state.rule.require_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                        showError('Please enter a valid email address.');
                        return;
                    }

                    saveBtn.disabled = true;
                    saveBtn.textContent = 'Saving to LMS & Preparing Pass...';

                    ajaxPost('ucc_hub_save_details', {
                        phone: state.phone,
                        proof_token: state.proofToken,
                        rule_id: state.rule ? state.rule.id : '',
                        page_id: cfg.pageId || 0,
                        page_slug: cfg.pageSlug || '',
                        page_title: cfg.pageTitle || '',
                        name: name,
                        age: age,
                        city: city,
                        email: email
                    }).then(function (res) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save Details & View Razorpay Pass →';
                        if (!res || !res.success) {
                            showError((res && res.data && res.data.message) || 'Could not save details.');
                            return;
                        }
                        state.student = Object.assign({}, state.student, { name: name, age: age, city: city, email: email });
                        state.step = 'pass';
                        markPaymentInitiated();
                        render();
                    }).catch(function (err) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save Details & View Razorpay Pass →';
                        showError(err.message || 'Could not save details.');
                    });
                });
            }
        }

        if (state.step === 'pass') {
            var editBtn = getEl('uccBtnEditDetails');
            if (editBtn) {
                editBtn.addEventListener('click', function () {
                    state.step = 'details';
                    render();
                });
            }
            var extBtn = getEl('uccBtnPayExt');
            if (extBtn) {
                extBtn.addEventListener('click', function () {
                    markPaymentInitiated();
                });
            }
            var rzpBtn = getEl('uccBtnPayRzp');
            if (rzpBtn) {
                rzpBtn.addEventListener('click', function () {
                    showError('');
                    rzpBtn.disabled = true;
                    rzpBtn.textContent = 'Opening Razorpay...';

                    Promise.all([
                        loadRazorpaySdk(),
                        ajaxPost('ucc_hub_rzp_create_order', {
                            phone: state.phone,
                            proof_token: state.proofToken,
                            rule_id: state.rule ? state.rule.id : ''
                        })
                    ]).then(function (results) {
                        var res = results[1];
                        if (!res || !res.success) {
                            throw new Error((res && res.data && res.data.message) || 'Could not start Razorpay payment.');
                        }
                        var o = res.data;
                        var rzp = new window.Razorpay({
                            key: o.key,
                            amount: o.amount,
                            currency: 'INR',
                            name: o.site,
                            description: o.title,
                            order_id: o.order_id,
                            prefill: o.prefill,
                            theme: { color: '#0b1e3d' },
                            modal: {
                                ondismiss: function () {
                                    rzpBtn.disabled = false;
                                    rzpBtn.textContent = 'Resume Razorpay Payment →';
                                    state.abandonedSent = true;
                                    ajaxPost('ucc_hub_payment_abandoned', {
                                        phone: state.phone,
                                        proof_token: state.proofToken,
                                        rule_id: state.rule ? state.rule.id : '',
                                        page_slug: cfg.pageSlug || ''
                                    }).catch(function () {});
                                    var hint = getEl('uccPayStatusHint');
                                    if (hint) hint.innerHTML = '<span style="color:#b45309;font-weight:700;">Payment paused. Click above whenever you are ready to complete.</span>';
                                }
                            },
                            handler: function (response) {
                                rzpBtn.textContent = 'Verifying Payment & Activating LMS...';
                                ajaxPost('ucc_hub_rzp_verify', {
                                    phone: state.phone,
                                    proof_token: state.proofToken,
                                    rule_id: state.rule ? state.rule.id : '',
                                    razorpay_order_id: response.razorpay_order_id,
                                    razorpay_payment_id: response.razorpay_payment_id,
                                    razorpay_signature: response.razorpay_signature
                                }).then(function (v) {
                                    if (v && v.success) {
                                        state.paid = true;
                                        window.location.href = v.data.redirect || state.lmsSsoUrl;
                                    } else {
                                        rzpBtn.disabled = false;
                                        rzpBtn.textContent = 'Retry Verification';
                                        showError((v && v.data && v.data.message) || 'Payment verification failed.');
                                    }
                                });
                            }
                        });
                        rzp.open();
                    }).catch(function (err) {
                        rzpBtn.disabled = false;
                        rzpBtn.textContent = 'Pay via Razorpay →';
                        showError(err.message || 'Could not initialize payment.');
                    });
                });
            }
        }
    }

    function markPaymentInitiated() {
        state.abandonedSent = false;
        ajaxPost('ucc_hub_payment_init', {
            phone: state.phone,
            proof_token: state.proofToken,
            rule_id: state.rule ? state.rule.id : '',
            page_slug: cfg.pageSlug || ''
        }).catch(function () {});
    }

    function openPassModal(rule, initialStep) {
        initDomRefs();
        state.mode = 'pass';
        state.rule = rule;
        state.targetForm = null;
        state.step = initialStep || 'phone';
        state.paid = false;
        state.abandonedSent = false;
        if (overlay) {
            overlay.classList.add('active');
            overlay.setAttribute('aria-hidden', 'false');
        }
        render();
    }

    function openFormGateModal(form, phoneDigits) {
        initDomRefs();
        state.mode = 'form_gate';
        state.rule = null;
        state.targetForm = form;
        state.phone = normalizeIndianPhone(phoneDigits);
        state.step = 'phone';
        if (overlay) {
            overlay.classList.add('active');
            overlay.setAttribute('aria-hidden', 'false');
        }
        render();
    }

    function completeFormGate(verifyRes) {
        var form = state.targetForm;
        closeModal();
        if (!form) return;

        // Inject proof token and verified phone/profile into the form
        var setHidden = function (name, val) {
            var el = form.querySelector('input[name="' + name + '"]');
            if (!el) {
                el = document.createElement('input');
                el.type = 'hidden';
                el.name = name;
                form.appendChild(el);
            }
            el.value = val;
        };
        setHidden('ucc_otp_proof', verifyRes.proof_token || '');
        setHidden('ucc_otp_enforced', '1');
        form.dataset.uccOtpVerified = '1';

        var tel = findPhoneInputInForm(form);
        if (tel && state.phone) tel.value = state.phone;

        // Helpful prefill for returning students on global forms
        if (verifyRes.student) {
            var s = verifyRes.student;
            var nameIn = form.querySelector('input[name*="name"]');
            var cityIn = form.querySelector('input[name*="city"]');
            var emailIn = form.querySelector('input[type="email"]');
            if (nameIn && !nameIn.value && s.name) nameIn.value = s.name;
            if (cityIn && !cityIn.value && s.city) cityIn.value = s.city;
            if (emailIn && !emailIn.value && s.email) emailIn.value = s.email;
        }

        // Re-trigger native submission (CF7 or standard form)
        var submitBtn = form.querySelector('input[type="submit"], button[type="submit"]');
        if (submitBtn) {
            submitBtn.click();
        } else if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    function findPhoneInputInForm(form) {
        if (!form) return null;
        return form.querySelector('input[type="tel"], input[name*="whatsapp"], input[name*="phone"], input[name*="mobile"]');
    }

    // 1. Intercept Pass-Page Trigger Buttons in Capture Phase
    if (cfg.activeRule) {
        document.addEventListener('click', function (e) {
            var rule = cfg.activeRule;
            var selector = rule.trigger_selector || '[data-mnd-open], .mmn-start-prep';
            var clicked = e.target.closest(selector);
            if (!clicked) return;

            var txt = (clicked.textContent || '').trim().toLowerCase();
            var targetText = (rule.trigger_text || '').trim().toLowerCase();
            var matchesText = !targetText || txt.indexOf(targetText) !== -1;

            if (rule.match_all_triggers || matchesText || clicked.classList.contains('mmn-start-prep')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                openPassModal(rule, 'phone');
            }
        }, true);
    }

    // 2. Auto-Resume Drop-off Link (?mmn_resume=...)
    if (cfg.resumeData && cfg.activeRule) {
        window.addEventListener('DOMContentLoaded', function () {
            var rd = cfg.resumeData;
            state.phone = rd.phone || '';
            state.proofToken = rd.proof_token || '';
            state.student = Object.assign({}, state.student, rd.student || {});
            state.skipDetails = true;
            state.leftAtPayment = true;
            openPassModal(cfg.activeRule, 'pass');
            markPaymentInitiated();
        });
    }

    // 3. Global All-WordPress-Forms Mobile OTP Interceptor (CF7 & WPForms)
    if (cfg.globalFormsOtp) {
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || !form.tagName || form.tagName !== 'FORM') return;
            if (form.closest('#uccPassModalOverlay')) return;
            if (!(form.classList.contains('wpcf7-form') || form.classList.contains('wpforms-form'))) return;

            var phoneIn = findPhoneInputInForm(form);
            if (!phoneIn) return;
            if (form.dataset.uccOtpVerified === '1') return;

            e.preventDefault();
            e.stopImmediatePropagation();
            openFormGateModal(form, phoneIn.value);
        }, true);
    }
})();

