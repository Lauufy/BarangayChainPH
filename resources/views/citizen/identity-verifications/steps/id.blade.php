{{-- STEP 2: ID --}}
<div data-panel="2" class="{{ $step === 2 ? '' : 'hidden' }} space-y-3">

    <div id="id-server-errors" role="alert"
        class="hidden rounded-md border border-(--red-600) bg-(--white) p-3 text-sm text-(--red-600) dark:bg-(--gray-800)"></div>

    <section
        class="space-y-4 rounded-lg bg-(--white) px-2 sm:px-4 py-4 shadow-sm ring-1 ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700)">
        <x-form.input light raised name="document_type" label="Type of ID" type="select" required
            placeholder="Select" error-message="Choose the type of ID you are scanning." :options="array_combine(array_keys($documentTypes), array_keys($documentTypes))" :value="$draft['document_type'] ?? null" />


        <fieldset id="id-fields" class="hidden space-y-4" disabled>
            <x-scanner.id-scanner target="document" target-back="document_back" upload-target="id-uploads" />

            <div id="id-uploads" class="space-y-4">
                <div class="space-y-3">
                    <x-form.upload-docu name="document" id="document" label="Front of ID" accept=".jpg,.jpeg,.png,.pdf"
                        :max-mb="5" text="Choose or capture the front of your ID" :preview-url="$draftPreviewUrls['document']"
                        :preview-name="$draftPreviewUrls['document'] ? 'Saved front of ID' : null"
                        :preview-is-image="filled(data_get($draft, 'document_path')) &&
                            strtolower(pathinfo((string) data_get($draft, 'document_path'), PATHINFO_EXTENSION)) !== 'pdf'"
                        capture="environment" data-id-upload="front" data-error-message="Upload the front of your ID."
                        :required="blank($draft['document_path'] ?? null)" />

                </div>

                <div id="id-back-upload" class="space-y-3" hidden>
                    <x-form.upload-docu name="document_back" id="document_back" label="Back of ID" accept=".jpg,.jpeg,.png,.pdf"
                        :max-mb="5" text="Choose or capture the back of your ID" :preview-url="$draftPreviewUrls['document_back']"
                        :preview-name="$draftPreviewUrls['document_back'] ? 'Saved back of ID' : null"
                        :preview-is-image="filled(data_get($draft, 'document_back_key')) &&
                            strtolower(pathinfo((string) data_get($draft, 'document_back_key'), PATHINFO_EXTENSION)) !== 'pdf'"
                        capture="environment" disabled data-id-upload="back" data-error-message="Upload the back of your ID." />
                </div>
            </div>
        </fieldset>
    </section>
</div>