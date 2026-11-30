<dialog id="privacy-consent-dialog" aria-labelledby="privacy-consent-title"
    class="m-auto max-h-[92dvh] w-[calc(100%-1rem)] max-w-3xl overflow-hidden rounded-lg bg-(--white) p-0 text-(--gray-900) shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm sm:rounded-xl dark:bg-(--gray-900) dark:text-(--gray-50)">
    <div class="flex max-h-[92dvh] flex-col">
        <header class="shrink-0 border-b border-(--gray-200) px-3 py-3 sm:px-6 sm:py-4 dark:border-(--gray-700)">
            <h2 id="privacy-consent-title" class="text-lg font-bold text-(--blue-900) sm:text-xl dark:text-(--blue-300)">
                Privacy Consent
            </h2>
            <p class="mt-0.5 text-xs text-(--gray-500) sm:mt-1 sm:text-sm dark:text-(--gray-400)">Identity Verification Privacy Notice</p>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain wrap-break-word px-3 py-3 text-xs leading-5 text-(--gray-700) sm:px-6 sm:py-4 sm:text-sm sm:leading-6 dark:text-(--gray-200)">
            <p class="text-xs text-(--gray-500) sm:text-sm dark:text-(--gray-400)">BarangayChain PH &mdash; Barangay San Luis,
                Antipolo City, Rizal</p>
            <p class="mt-1 text-[11px] text-(--gray-500) sm:text-xs dark:text-(--gray-400)">In compliance with Republic Act No. 10173
                (Data Privacy Act of 2012)
            </p>

            <div class="mt-4 space-y-4 sm:mt-5 sm:space-y-5">
                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">1. Why This Notice Exists</h4>
                    <p class="mt-1">
                        Before you can use barangay services on <strong>BarangayChain PH</strong>, you must verify your
                        identity. This notice explains what personal data we collect during identity verification, why we
                        collect it, and how we protect it. It supplements our general <a href="{{ route('privacy') }}"
                            target="_blank" rel="noopener"
                            class="text-(--blue-700) underline dark:text-(--blue-300)">Privacy Policy</a>.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">2. Data We Collect for Identity
                        Verification</h4>
                    <p class="mt-1">In line with the principle of proportionality, we collect only what is needed to
                        confirm that you are a real person and the owner of the ID you submit:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-4 sm:pl-5">
                        <li><strong>Personal Details:</strong> Your name, date of birth, address, and other details you
                            enter in the verification form.</li>
                        <li><strong>Government-Issued ID:</strong> A photo or scan of your valid ID, and the ID number
                            written on it.</li>
                        <li><strong>Selfie Photo:</strong> A photo of your face, taken with your device camera or uploaded,
                            used to compare you with your ID.</li>
                        <li><strong>Verification Records:</strong> Your submission dates, review status (pending, verified,
                            or rejected), rejection reasons, and the staff member who reviewed it.</li>
                    </ul>
                    <p class="mt-2">
                        Your ID photo and selfie are <strong>sensitive personal information</strong> and are handled with
                        extra care.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">3. Purpose of Processing</h4>
                    <p class="mt-1">Your identity data is used only for the following purposes:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-4 sm:pl-5">
                        <li>Confirming that you are a real person and the rightful owner of the submitted ID;</li>
                        <li>Allowing authorized barangay personnel to approve or reject your verification;</li>
                        <li>Preventing fake accounts, impersonation, and duplicate use of the same ID; and</li>
                        <li>Unlocking access to barangay services such as clearances, permits, and certificates.</li>
                    </ul>
                    <p class="mt-2">We will not use your ID or selfie for advertising or for any purpose unrelated to
                        barangay services.</p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">4. How We Handle Your ID Number
                    </h4>
                    <p class="mt-1">
                        To detect duplicate use of the same ID, your ID number is converted into a <strong>one-way
                            hash</strong>. The system compares hashes only, so it can tell that an ID was already used
                        without keeping a readable copy of the number for that check.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">5. Storage, Access, and
                        Security</h4>
                    <ul class="mt-2 list-disc space-y-1 pl-4 sm:pl-5">
                        <li>ID images and selfies are kept in <strong>private storage</strong> and are not publicly
                            accessible.</li>
                        <li>Only authorized barangay administrators and staff with the proper permission can view your
                            verification files, and only to review your submission.</li>
                        <li>Your files are <strong>never placed on the blockchain</strong>. The blockchain only holds
                            document hashes and approval timestamps for issued permits.</li>
                        <li>We use encrypted connections (HTTPS), role-based access control, and audit logs to protect your
                            data.</li>
                    </ul>
                    <p
                        class="mt-2 rounded-md border border-(--amber-500) bg-[color-mix(in_srgb,var(--amber-500)_15%,transparent)] p-2.5 text-(--gray-900) sm:p-3 dark:text-(--gray-50)">
                        <strong>Security Reminder:</strong> No online system is completely risk-free. Upload your ID only on
                        a trusted device and network, never share your password or OTP, and make sure you are on the
                        official BarangayChain PH website.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">6. Sharing of Your Data</h4>
                    <p class="mt-1">
                        We do not sell or trade your identity data. It is shared only with authorized Barangay San Luis
                        personnel performing official duties, or when disclosure is required by law, a court order, or a
                        lawful request from a government agency.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">7. Retention and Disposal</h4>
                    <p class="mt-1">
                        Your ID photo, selfie, and verification records are kept only as long as needed for the purposes
                        above and in accordance with the records retention schedules of the <em>National Archives of the
                            Philippines (R.A. 9470)</em> and the Commission on Audit (COA). After that period, they are
                        securely deleted or anonymized.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">8. Your Rights as a Data
                        Subject</h4>
                    <p class="mt-1">Under the Data Privacy Act of 2012, you have the right to:</p>
                    <ul class="mt-2 list-disc space-y-1 pl-4 sm:pl-5">
                        <li><strong>Be informed</strong> about how your identity data is used;</li>
                        <li><strong>Access</strong> the identity information we hold about you;</li>
                        <li><strong>Correct</strong> wrong or outdated details;</li>
                        <li><strong>Object, or request blocking or erasure</strong>, subject to legal record-keeping duties;
                            and</li>
                        <li><strong>File a complaint</strong> with the National Privacy Commission (NPC).</li>
                    </ul>
                    <p class="mt-2">
                        If you withdraw your consent or ask for your identity data to be deleted, you may lose access to
                        services that require a verified identity.
                    </p>
                </section>

                <section>
                    <h4 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">9. Data Protection Officer
                        (DPO)</h4>
                    <p class="mt-1">To use your rights or ask a question about this notice, contact our Data Protection
                        Officer:</p>
                    <div
                        class="mt-2 rounded-md border border-(--gray-200) bg-(--gray-50) p-3 sm:p-4 dark:border-(--gray-700) dark:bg-(--gray-900)">
                        <p><strong>Data Protection Officer &mdash; BarangayChain PH</strong></p>
                        <p>Office of the Punong Barangay / Barangay Secretary</p>
                        <p>Barangay San Luis Hall, Antipolo City, Rizal, Philippines</p>
                    </div>
                </section>
            </div>
        </div>

        <footer class="shrink-0 border-t border-(--gray-200) bg-(--white) px-3 py-3 sm:px-6 sm:py-4 dark:border-(--gray-700) dark:bg-(--gray-900)">
            <p class="text-[11px] leading-4 text-(--gray-500) sm:text-xs sm:leading-5 dark:text-(--gray-400)">
                <strong>Consent notice:</strong> By accepting, you confirm that you have read this notice and consent to
                the processing of your personal data as described above.
            </p>
            <p class="mt-2 text-xs font-medium text-(--gray-900) sm:mt-3 sm:text-sm dark:text-(--gray-50)">
                Do you agree to the use of your personal data for identity verification?
            </p>
            <div class="mt-2.5 flex items-center justify-end gap-2 sm:mt-3">
                <button type="button" id="privacy-cancel" autofocus
                    class="inline-flex flex-1 items-center justify-center rounded-md border border-(--gray-300) bg-(--white) px-3 py-2 text-xs font-semibold text-(--gray-700) transition hover:bg-(--gray-50) focus-visible:ring-2 focus-visible:ring-(--blue-300) focus-visible:outline-none sm:flex-none sm:px-5 sm:py-2 sm:text-sm dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Cancel</button>
                <button type="button" id="privacy-accept"
                    class="inline-flex flex-1 items-center justify-center rounded-md bg-(--blue-600) px-3 py-2 text-xs font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:ring-2 focus-visible:ring-(--blue-600) focus-visible:outline-none sm:flex-none sm:px-5 sm:py-2 sm:text-sm">I Accept</button>
            </div>
        </footer>
    </div>
</dialog>