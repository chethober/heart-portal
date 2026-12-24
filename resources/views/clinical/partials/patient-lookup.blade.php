{{--
    Registered-patient check for the dashboard patient step: when a national ID is typed, asks the
    server (patients.lookup) whether it belongs to a patient of this hospital. A registered
    patient's details are filled in and their admission numbers offered; a new one is flagged as
    such, and an ID whose check digit is wrong is warned about (non-Iranian IDs may still be saved).
--}}
<script>
    window.patientLookup = (function () {
        const url = @js(route('patients.lookup'));
        const fields = ['first_name', 'last_name', 'dob', 'phone_number', 'gender'];
        const input = document.getElementById('nationalID');
        const status = document.getElementById('nationalID-status');
        const admissionInput = document.getElementById('admission_number');
        const admissionList = document.getElementById('patient-admissions');
        const admissionBar = document.getElementById('admission-info-bar');
        const admissionBomiWrap = document.getElementById('admission-info-bomi-wrap');
        const admissionBomi = document.getElementById('admission-info-bomi');
        const admissionPhysician = document.getElementById('admission-info-physician');
        const admissionPhones = document.getElementById('admission-info-phones');
        const admissionDate = document.getElementById('admission-info-date');
        let timer = null;
        let last = null;
        let currentPatient = null;

        const digits = (value) => value.replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[\s-]/g, '');

        function show(text, colour, link) {
            if (!status) return;
            status.textContent = text;
            status.style.color = colour;
            if (link) {
                const a = document.createElement('a');
                a.href = link; a.target = '_blank'; a.textContent = ' View record'; a.style.textDecoration = 'underline';
                status.appendChild(a);
            }
        }

        function updateAdmissionBar() {
            if (!admissionBar || !admissionInput) return;
            const num = digits(admissionInput.value.trim());
            const admissions = currentPatient?.admissions ?? [];
            const match = num !== '' ? admissions.find((a) => a.number && digits(String(a.number)) === num) : null;

            if (!match) {
                admissionBar.hidden = true;
                if (admissionBomiWrap) admissionBomiWrap.hidden = true;
                if (admissionBomi) admissionBomi.textContent = '—';
                if (admissionPhysician) admissionPhysician.textContent = '—';
                if (admissionPhones) admissionPhones.textContent = '—';
                if (admissionDate) admissionDate.textContent = '—';
                return;
            }

            const otherPhones = [currentPatient?.home_phone, currentPatient?.emergency_phone].filter(Boolean).join(' / ');
            const dateText = [match.admitted_on, match.admitted_at].filter(Boolean).join(' ');

            if (admissionBomi) admissionBomi.textContent = match.bomi || '—';
            if (admissionBomiWrap) admissionBomiWrap.hidden = !match.bomi;
            if (admissionPhysician) admissionPhysician.textContent = match.physician || '—';
            if (admissionPhones) admissionPhones.textContent = otherPhones || '—';
            if (admissionDate) admissionDate.textContent = dateText || '—';
            admissionBar.hidden = false;
        }

        // The patient's admission numbers, offered as suggestions for the admission number field.
        function setAdmissions(admissions) {
            if (!admissionList) return;
            admissionList.replaceChildren(...admissions.filter((admission) => admission.number)
                .map((admission) => new Option(admission.label, admission.number)));
        }

        async function check(fill = true) {
            const id = digits(input.value.trim());
            if (id.length < 5) { show('', ''); currentPatient = null; setAdmissions([]); updateAdmissionBar(); last = null; return; }
            if (id === last && fill) return;
            last = id;

            let result;
            try {
                const response = await fetch(url + '?nationalID=' + encodeURIComponent(id), { headers: { 'Accept': 'application/json' } });
                if (!response.ok) return;
                result = await response.json();
            } catch (e) { return; }
            if (digits(input.value.trim()) !== id) return; // typed on meanwhile

            if (result.patient) {
                currentPatient = result.patient;
                if (fill) {
                    const form = input.form;
                    fields.forEach((name) => {
                        const el = form.elements[name];
                        const value = result.patient[name] ?? '';
                        if (el && value !== '' && el.value !== value) {
                            el.value = value;
                            el.dispatchEvent(new Event('input', { bubbles: true }));
                            el.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                }
                setAdmissions(result.patient.admissions);
                updateAdmissionBar();
                show('Registered patient: ' + result.patient.first_name + ' ' + result.patient.last_name + (fill ? ' — details filled in.' : '.'), '#15803d', result.patient.url);
            } else {
                currentPatient = null;
                setAdmissions([]);
                updateAdmissionBar();
                show(result.valid ? 'New patient — they will be registered when you start a study.' : 'Check the national ID: its check digit is not valid.', result.valid ? '#4b5563' : '#b45309');
            }
        }

        if (input) {
            input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => check(true), 500); });
            input.addEventListener('change', () => { clearTimeout(timer); check(true); });
            if (input.value.trim() !== '') check(false);
        }

        if (admissionInput) {
            admissionInput.addEventListener('input', updateAdmissionBar);
            admissionInput.addEventListener('change', updateAdmissionBar);
        }

        return { check: (fill) => input && check(fill) };
    })();
</script>
