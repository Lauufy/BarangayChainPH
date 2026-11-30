<dialog id="application-privacy-consent-dialog" aria-labelledby="application-privacy-consent-title"
    class="m-auto max-h-[90dvh] w-[calc(100%-1rem)] max-w-3xl overflow-hidden rounded-xl bg-(--white) p-0 text-(--gray-900) shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm dark:bg-(--gray-900) dark:text-(--gray-50)">
    <div class="flex max-h-[90dvh] flex-col">
        <header class="shrink-0 border-b border-(--gray-200) px-4 py-4 dark:border-(--gray-700) sm:px-6">
            <h2 id="application-privacy-consent-title" class="text-xl font-bold text-(--blue-900) dark:text-(--blue-300)">
                Privacy Consent
            </h2>
            <p class="{{ $muted }} mt-1 text-sm">Application Privacy Notice</p>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-4 text-sm leading-6 text-(--gray-700) dark:text-(--gray-200) sm:px-6">
            <p class="{{ $muted }} text-sm">BarangayChain PH &mdash; Barangay San Luis, Antipolo City, Rizal</p>
            <p class="{{ $muted }} mt-1 text-xs">In compliance with Republic Act No. 10173 (Data Privacy Act of 2012)</p>

            <div class="mt-5 space-y-5">
                <section>
                    <h3 class="{{ $h4 }}">1. What we collect</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li><strong>Verified profile details:</strong> your name, address, age, birthdate, and other details from your verified profile.</li>
                        <li><strong>Application information:</strong> the answers you entered for this {{ $service['title'] }}.</li>
                        @if ($requirements->isNotEmpty())
                            <li><strong>Supporting documents:</strong> the files you attached to this application.</li>
                        @endif
                    </ul>
                </section>

                <section>
                    <h3 class="{{ $h4 }}">2. Why we collect it</h3>
                    <p class="mt-1">
                        Your data is used only to process this application: to let barangay personnel review it, to issue
                        your document, and to keep an official record. It is not used for advertising or for any purpose
                        unrelated to barangay services.
                    </p>
                </section>

                <section>
                    <h3 class="{{ $h4 }}">3. Storage and security</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li>Uploaded files are kept in private storage, not publicly accessible.</li>
                        <li>Only authorized barangay staff can view your application, and only to process it.</li>
                        <li>Your files and personal details are <strong>never placed on the blockchain</strong>. It only holds document hashes and approval timestamps for issued documents.</li>
                        <li>We use encrypted connections (HTTPS), role-based access, and audit logs.</li>
                    </ul>
                </section>

                <section>
                    <h3 class="{{ $h4 }}">4. Sharing and retention</h3>
                    <p class="mt-1">
                        We do not sell or trade your data. It is shared only with authorized Barangay San Luis personnel,
                        or when required by law, a court order, or a lawful request from a government agency. Records are
                        kept only as long as needed and according to government records retention rules, then securely
                        deleted or anonymized.
                    </p>
                </section>

                <section>
                    <h3 class="{{ $h4 }}">5. Your rights</h3>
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

        <footer class="shrink-0 border-t border-(--gray-200) bg-(--white) px-4 py-4 dark:border-(--gray-700) dark:bg-(--gray-900) sm:px-6">
            <p class="{{ $muted }} text-xs">
                <strong>Consent notice:</strong> By accepting, you confirm that you have read this notice and consent
                to the processing of your personal data as described above.
            </p>
            <p class="mt-3 text-sm font-medium text-(--gray-800) dark:text-(--gray-100)">
                Do you agree to the use of your personal data for this application?
            </p>
            <div class="mt-3 flex items-center justify-end gap-2">
                <button type="button" id="privacy-cancel" autofocus
                    class="{{ $btn }} flex-1 border border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) sm:flex-none dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">Cancel</button>
                <button type="button" id="privacy-accept"
                    class="{{ $btn }} flex-1 bg-(--blue-600) text-(--white) hover:bg-(--blue-700) focus-visible:ring-(--blue-600) sm:flex-none">Accept and continue</button>
            </div>
        </footer>
    </div>
</dialog>
