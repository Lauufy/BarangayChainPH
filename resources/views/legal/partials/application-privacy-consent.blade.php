<dialog id="application-privacy-consent-dialog" aria-labelledby="application-privacy-consent-title"
    class="m-auto max-h-[92dvh] w-[calc(100%-1rem)] max-w-3xl overflow-hidden rounded-lg bg-(--white) p-0 text-(--gray-900) shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm sm:rounded-xl dark:bg-(--gray-900) dark:text-(--gray-50)">
    <div class="flex max-h-[92dvh] flex-col">
        <header class="shrink-0 border-b border-(--gray-200) px-3 py-3 sm:px-6 sm:py-4 dark:border-(--gray-700)">
            <h2 id="application-privacy-consent-title" class="text-lg font-bold text-(--blue-900) sm:text-xl dark:text-(--blue-300)">
                Privacy Consent
            </h2>
            <p class="mt-0.5 text-xs text-(--gray-500) sm:mt-1 sm:text-sm dark:text-(--gray-400)">Application Privacy Notice</p>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain wrap-break-word px-3 py-3 text-xs leading-5 text-(--gray-700) sm:px-6 sm:py-4 sm:text-sm sm:leading-6 dark:text-(--gray-200)">
            <p class="text-xs text-(--gray-500) sm:text-sm dark:text-(--gray-400)">BarangayChain PH &mdash; Barangay San Luis, Antipolo City, Rizal</p>
            <p class="mt-1 text-[11px] text-(--gray-500) sm:text-xs dark:text-(--gray-400)">In compliance with Republic Act No. 10173 (Data Privacy Act of 2012)</p>

            <div class="mt-4 space-y-4 sm:mt-5 sm:space-y-5">
                <section>
                    <h3 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">1. What we collect</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-4 sm:pl-5">
                        <li><strong>Verified profile details:</strong> your name, address, age, birthdate, and other details from your verified profile.</li>
                        <li><strong>Application information:</strong> the answers you entered for this {{ $service['title'] }}.</li>
                        @if ($requirements->isNotEmpty())
                            <li><strong>Supporting documents:</strong> the files you attached to this application.</li>
                        @endif
                    </ul>
                </section>

                <section>
                    <h3 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">2. Why we collect it</h3>
                    <p class="mt-1">
                        Your data is used only to process this application: to let barangay personnel review it, to issue
                        your document, and to keep an official record. It is not used for advertising or for any purpose
                        unrelated to barangay services.
                    </p>
                </section>

                <section>
                    <h3 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">3. Storage and security</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-4 sm:pl-5">
                        <li>Uploaded files are kept in private storage, not publicly accessible.</li>
                        <li>Only authorized barangay staff can view your application, and only to process it.</li>
                        <li>Your files and personal details are <strong>never placed on the blockchain</strong>. It only holds document hashes and approval timestamps for issued documents.</li>
                        <li>We use encrypted connections (HTTPS), role-based access, and audit logs.</li>
                    </ul>
                </section>

                <section>
                    <h3 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">4. Sharing and retention</h3>
                    <p class="mt-1">
                        We do not sell or trade your data. It is shared only with authorized Barangay San Luis personnel,
                        or when required by law, a court order, or a lawful request from a government agency. Records are
                        kept only as long as needed and according to government records retention rules, then securely
                        deleted or anonymized.
                    </p>
                </section>

                <section>
                    <h3 class="text-sm font-bold text-(--blue-900) sm:text-base dark:text-(--blue-300)">5. Your rights</h3>
                    <p class="mt-1">
                        Under the Data Privacy Act you may be informed about, access, correct, object to, or request
                        erasure of your data, and file a complaint with the National Privacy Commission. To use these
                        rights, contact the Data Protection Officer at the Office of the Punong Barangay / Barangay
                        Secretary, Barangay San Luis Hall, Antipolo City, Rizal. See our full
                        <a href="{{ route('privacy') }}" target="_blank" rel="noopener"
                            class="text-(--blue-700) underline dark:text-(--blue-300)">Privacy Policy</a>.
                    </p>
                </section>
            </div>
        </div>

        <footer class="shrink-0 border-t border-(--gray-200) bg-(--white) px-3 py-3 sm:px-6 sm:py-4 dark:border-(--gray-700) dark:bg-(--gray-900)">
            <p class="text-[11px] leading-4 text-(--gray-500) sm:text-xs sm:leading-5 dark:text-(--gray-400)">
                <strong>Consent notice:</strong> By accepting, you confirm that you have read this notice and consent
                to the processing of your personal data as described above.
            </p>
            <p class="mt-2 text-xs font-medium text-(--gray-800) sm:mt-3 sm:text-sm dark:text-(--gray-100)">
                Do you agree to the use of your personal data for this application?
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