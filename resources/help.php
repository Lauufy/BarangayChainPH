<?php

return [
    ['Permits & Clearances', 'bg-rose-500/20 text-rose-500', [
        [
            'How to apply for a barangay clearance',
            'Send your request online using your verified account.',
            true,
            <<<'MARKDOWN'
            1. Verify your account first in [Identity Verification](/citizen/identity-verification).
            2. Open [Barangay Clearance](/citizen/barangay-clearance) from Services.
            3. Check the details already filled in for you.
            4. Choose your Purpose and the ID presented. Check your Contact number and choose the year you started living here. The voter registration number is optional.
            5. Upload a clear copy of your valid government ID (JPG, PNG, or PDF, up to 10 MB).
            6. Check the Permit preview, then click Review and submit.
            7. Save your application reference number. You can track your request in [Applications](/citizen/applications).
            MARKDOWN,
        ],
        [
            'How to apply for a barangay business clearance',
            'Apply for a new business or renew an old one.',
            false,
            <<<'MARKDOWN'
            1. Open [Barangay Business Clearance](/citizen/business-clearance) from Services.
            2. Choose New application or Renewal.
            3. Enter the business name, address, owner, ownership type, business activity, and contact number.
            4. Upload your DTI or SEC registration.
            5. For a new business, enter the paid-up capital. For a renewal, upload your previous barangay business clearance.
            6. You may also upload a health or sanitation permit and other documents. These are optional.
            7. Check the preview, then click Review and submit.

            Files must be clear JPG, PNG, or PDF, up to 10 MB each. Track your request in [Applications](/citizen/applications).
            MARKDOWN,
        ],
        [
            'What you need for a barangay clearance',
            'Prepare these before you apply.',
            false,
            <<<'MARKDOWN'
            - A verified account
            - Your contact number
            - The year you started living in the barangay
            - Your purpose for the clearance
            - A clear copy of your valid government ID
            - Your voter registration number (optional)

            If the office asks for a Certificate of Residency, choose that service instead. It needs a valid government ID and proof of residency.
            MARKDOWN,
        ],
        [
            'How to track your permit request',
            'See the status of your application.',
            false,
            <<<'MARKDOWN'
            Open [Applications](/citizen/applications) and select your request. Here is what each status means:

            - Pending: Waiting for staff to review it.
            - Processing: Staff are reviewing or preparing it.
            - Resubmission required or Resubmit needed: Something needs to be fixed. Read the instructions, click Resubmit, and send the changes.
            - Approved: Your request is approved. Check [Documents](/citizen/documents) to see if your PDF is ready.
            - Rejected: Your request was declined. Read the reason before applying again.
            - Cancelled: The request is closed.

            Check [Notifications](/citizen/notifications) for updates. If you have a question, use the ticket on your application. When asking staff, give them your application reference number.
            MARKDOWN,
        ],
        [
            'How to check barangay clearance fees',
            'Ask staff how much to pay and where.',
            false,
            <<<'MARKDOWN'
            1. Open your application and read any instructions from staff.
            2. If the fee is not clear, ask in the application ticket before you pay. Include your reference number and ask how much to pay, where to pay, and how to get a receipt.
            3. Keep your receipt together with your reference number.

            If you have not applied yet, or the ticket is closed, [open a support ticket](/citizen/help-center/tickets/create).
            MARKDOWN,
        ],
        [
            'How to save an approved barangay clearance',
            'Download and keep your PDF.',
            false,
            <<<'MARKDOWN'
            1. Open [Documents](/citizen/documents) and find your approved clearance. If it says Awaiting blockchain confirmation, check again later.
            2. Click View Document, then Download PDF.
            3. Save the file. Print it if you need a paper copy.

            Downloads are limited. Each successful download uses one, so keep your original PDF safe. If you have no downloads left, or the download keeps failing, [open a support ticket](/citizen/help-center/tickets/create). Include your reference number and any error message.
            MARKDOWN,
        ],
        [
            'How to renew a barangay permit or clearance',
            'Renew your business or personal clearance.',
            false,
            <<<'MARKDOWN'
            For a business clearance:

            1. Open Services, then Barangay Business Clearance.
            2. Select Renewal.
            3. Enter your current business details.
            4. Attach your business registration and previous clearance.
            5. Submit, then track it in Applications.

            For a personal clearance, ask staff which service to use.
            MARKDOWN,
        ],
        [
            'What to do if your application is rejected',
            'Read the reason, then decide what to do next.',
            false,
            <<<'MARKDOWN'
            1. Open your request and read why it was rejected.
            2. If the reason is not clear, ask staff in the Help Center and give your reference number.
            3. Find out what needs to change before you apply again.

            If the status says Resubmission required, do not make a new request. Open the same application and resubmit it.
            MARKDOWN,
        ],
        [
            'How long does permit processing take?',
            'Check your progress and tell staff your deadline.',
            false,
            <<<'MARKDOWN'
            Check Applications for the current status and Notifications for messages from staff. If staff ask for a correction, send it through the same request so the review can continue.

            If you have a deadline, tell staff your reference number, the date you applied, and the date you need the document.
            MARKDOWN,
        ],
        [
            'What smart contracts do during permit processing',
            'How blockchain is used in your application.',
            false,
            <<<'MARKDOWN'
            Barangay staff review your application and decide if it is approved. When your document is issued, the system saves a record on the blockchain. This record is used to check the document later. If a document is cancelled by the office (revoked), that can be recorded too.

            To see the decision on your request, check Applications. To check an issued document, use the public verification page.
            MARKDOWN,
        ],
        [
            'How blockchain helps protect permit records',
            'How the system helps detect fake or changed documents.',
            false,
            <<<'MARKDOWN'
            Each issued permit has a reference number and a unique digital code for the file. When someone verifies it, the system compares the file with the official record. This helps find changes and shows if a document has been revoked.

            Keep your original PDF. A copied QR code alone does not prove that a document is real.
            MARKDOWN,
        ],
        [
            'How to cancel or correct a submitted application',
            'What you can do depends on the status of your request.',
            false,
            <<<'MARKDOWN'
            To cancel: Open [Applications](/citizen/applications), select your request, and click Cancel application. Give your reason and confirm. You can only do this while the status is Pending and within 2 hours after you submit.

            If staff asked for a correction: Read their instructions, click Resubmit, and fix the fields or files they asked for.

            If your request is already being reviewed and you found a mistake: Ask staff through the application ticket.

            If there is a mistake on an approved document: Send staff the reference number and tell them which detail is wrong. Do not edit the document.
            MARKDOWN,
        ],
        [
            'How to submit an online application and fix upload errors',
            'Fill out the form, check it, and submit.',
            false,
            <<<'MARKDOWN'
            1. Verify your identity first.
            2. Open [Services](/citizen/services) and choose the document you need.
            3. Check the details already filled in for you.
            4. Fill in the required fields and attach the listed documents (JPG, PNG, or PDF, up to 10 MB each).
            5. Check the Permit preview, then click Review and submit.
            6. Save your reference number.

            If you see an error, fix the highlighted field. You may need to select your files again.

            If you are not sure your request was sent, check [Applications](/citizen/applications) before trying again. If it says you already have an open request, open it there to check its status or send a correction.
            MARKDOWN,
        ],
    ]],
    ['Certificates', 'bg-blue-500/20 text-blue-500', [
        [
            'How to request a certificate of residency',
            'Prepare a government ID and proof of your San Luis address.',
            false,
            <<<'MARKDOWN'
            1. Open [Certificate of Residency](/citizen/certificate-of-residency) from Services.
            2. Choose your purpose, such as school or work. Add remarks if needed.
            3. Upload a valid government ID and proof of residency, such as a utility bill. Make sure they are easy to read.
            4. Submit, then track it in Applications.
            MARKDOWN,
        ],
        [
            'How to request a certificate of indigency',
            'Request a certificate for assistance programs.',
            false,
            <<<'MARKDOWN'
            1. Open [Certificate of Indigency](/citizen/certificate-of-indigency) from Services.
            2. Choose your purpose, such as scholarship, medical help, or financial help. If it is not listed, choose Others and describe it.
            3. Check your details and submit.

            Barangay staff will check if you qualify. Look at Applications and Notifications for their decision or questions.
            MARKDOWN,
        ],
        [
            'How to request a Cedula or Community Tax Certificate',
            'Prepare your ID, occupation, contact number, and yearly income.',
            false,
            <<<'MARKDOWN'
            1. Open [Cedula / Resident Certificate](/citizen/cedula) from Services.
            2. Enter your occupation and check your contact number. Your TIN is optional.
            3. Choose your yearly income. The choices are from ₱10,000 to ₱50,000. If you earn more than ₱50,000, choose Others and type the exact amount (up to 2 decimal places). If none of the choices fit you, ask staff.
            4. Upload a clear copy of your valid government ID (JPG, PNG, or PDF, up to 10 MB).
            5. Check the preview and submit. Track it in [Applications](/citizen/applications).

            Need proof that you live in Barangay San Luis? Ask the requesting office if they need a [Certificate of Residency](/citizen/certificate-of-residency).
            MARKDOWN,
        ],
        [
            'How to ask for a certificate of good moral character',
            'This certificate is not in the online services, so ask the barangay.',
            false,
            <<<'MARKDOWN'
            [Open a support ticket](/citizen/help-center/tickets/create) and tell staff:

            - That you need a Certificate of Good Moral Character
            - Who is asking for it
            - When you need it

            Also ask if Barangay San Luis issues it and what you need to bring.
            MARKDOWN,
        ],
        [
            'How to ask for a first-time job seeker certificate',
            'Ask staff for help with your first job application.',
            false,
            <<<'MARKDOWN'
            This certificate has its own requirements. Open a Help Center ticket and say that you are applying for your first job. Ask:

            - What documents to prepare
            - Where to submit them
            - If you need to go in person

            If your employer gave you a checklist, include the exact certificate name written there.
            MARKDOWN,
        ],
        [
            'How to save your digital certificate',
            'Download your certificate from Documents.',
            false,
            <<<'MARKDOWN'
            1. After approval, open [Documents](/citizen/documents) and find your certificate.
            2. Click View Document.
            3. When it says Blockchain confirmed, click Download PDF.
            4. Check the name, purpose, and issue date before you give it to anyone.

            Downloads are limited, so save the original PDF. Print it if you need a paper copy. If you have no downloads left, [open a support ticket](/citizen/help-center/tickets/create) with your reference number.
            MARKDOWN,
        ],
        [
            'How to correct information on a certificate',
            'Tell staff which detail is wrong.',
            false,
            <<<'MARKDOWN'
            1. Open Documents and find the certificate reference number.
            2. Send a Help Center ticket with the reference number, the wrong detail, and the correct one.
            3. Ask what proof staff need before you send any ID.

            If you get a new copy, use the one staff confirm is current.
            MARKDOWN,
        ],
        [
            'How to check certificate validity and expiration',
            'Check the dates and ask what the receiving office accepts.',
            false,
            <<<'MARKDOWN'
            Look for the issue date and expiry date (if any) on your certificate. Use the public verification page to check if it is still valid.

            Some schools or employers want a recently issued copy, so ask them first.
            MARKDOWN,
        ],
        [
            'How to check that a digital barangay certificate is genuine',
            'Help others confirm that your certificate is real.',
            false,
            <<<'MARKDOWN'
            1. Give the person the original PDF and its permit number or QR code.
            2. They open the public verification page, enter the number, and upload the file.
            3. They compare the result with the certificate.

            If the details do not match, ask the barangay that issued it to check.
            MARKDOWN,
        ],
    ]],
    ['Verification & QR', 'bg-violet-500/20 text-violet-500', [
        [
            'How to verify your permit using QR',
            'Scan the QR code, then compare the details.',
            true,
            <<<'MARKDOWN'
            1. Scan the QR code with your phone camera to open the BarangayChain PH verification page.
            2. You will see Registry Database Check Only. Compare the permit number, document type, and dates with your copy.
            3. For a full check, click Upload original PDF for blockchain check and choose your original PDF (up to 10 MB).
            4. Click Verify uploaded file and read the result.

            JPG and PNG images can only be checked for differences in the details.
            MARKDOWN,
        ],
        [
            'How to verify a document using its reference number',
            'Use this if you cannot scan the QR code.',
            false,
            <<<'MARKDOWN'
            1. Open [Verify a permit](/verify).
            2. Enter the permit number printed on the document or its QR reference.
            3. Choose the file (PDF, JPG, or PNG, up to 10 MB).
            4. Click Verify uploaded file.

            If the number is not found, check each letter and number again. The application reference is different: use it only when asking staff about your request.
            MARKDOWN,
        ],
        [
            'Understanding blockchain-verified documents',
            'What the system checks when you upload a file.',
            true,
            <<<'MARKDOWN'
            When you upload a file, the system checks it against the official record and the blockchain.

            - Only the original PDF can be fully verified.
            - Images can only be checked for differences in the details.
            - Scanning the QR code only checks the registry. To check the file itself, click Upload original PDF for blockchain check on the result page.
            MARKDOWN,
        ],
        [
            'What the document verification results mean',
            'Understand each result and what to do next.',
            false,
            <<<'MARKDOWN'
            - Valid document: After scanning the QR code, it means the document is in the registry. After uploading the original PDF, it means the file passed the check.
            - Not valid: The QR code did not match a current permit. Make sure you have the latest copy. If it still shows, ask the office that issued it.
            - File could not be authenticated: The file did not pass. Check the permit number and upload the original PDF. A photo or scan cannot be fully verified.
            - Expired: The document is past its validity date.
            - Permit Revoked: The office has cancelled this document. Ask if there is a new one.
            - Cannot verify right now: The service is temporarily unavailable. Try again later.
            MARKDOWN,
        ],
        [
            'What to do if a QR code will not scan',
            'Try again or type the permit number.',
            false,
            <<<'MARKDOWN'
            1. Lay the document flat, avoid glare, and make sure the whole QR code is visible.
            2. If it still does not scan, open [Verify a permit](/verify) and type the permit number.

            Only the original PDF can be fully verified. If you still need help, tell staff what message you saw.
            MARKDOWN,
        ],
        [
            'How to report a suspicious document',
            'Send a private report with the details.',
            false,
            <<<'MARKDOWN'
            1. Check the document on the public verification page first.
            2. Write down the result and what looks wrong, such as a different issue date.
            3. If you have an account, send a Help Center ticket. If not, contact Barangay San Luis directly.

            Share personal information only through the channel staff give you.
            MARKDOWN,
        ],
    ]],
    ['Account & Identity', 'bg-emerald-500/20 text-emerald-500', [
        [
            'How to create a BarangayChain PH account',
            'Sign up before you request a service.',
            false,
            <<<'MARKDOWN'
            1. Open [Register](/register).
            2. Choose email or mobile number.
            3. Enter your user name, create a password, and type it again.
            4. Accept the terms.
            5. Enter the one-time code sent to you, if asked.

            After signing in, complete [Identity Verification](/citizen/identity-verification) before applying. Use your legal name exactly as shown on your ID.
            MARKDOWN,
        ],
        [
            'Completing digital identity verification',
            'Prepare your details, ID, and a selfie.',
            true,
            <<<'MARKDOWN'
            1. Open [Identity Verification](/citizen/identity-verification).
            2. Personal Info: Enter your legal name and check your contact and address.
            3. ID Upload: Choose your ID type and upload clear photos of the front and back (JPG, PNG, or PDF, up to 5 MB each).
            4. Face Scan: Allow the camera and take a selfie in good light. Click Retake if your face is not clear.
            5. Read the privacy notice, check your details, and click Submit.

            Go back to Identity Verification to see the result before applying. If the camera does not open, allow it in your browser settings or use another device.
            MARKDOWN,
        ],
        [
            'What to do when identity verification is pending or needs resubmission',
            'Check your status and replace only what staff ask for.',
            false,
            <<<'MARKDOWN'
            Open [Identity Verification](/citizen/identity-verification) to see your status:

            - Pending: Barangay staff are checking it. Watch your [Notifications](/citizen/notifications).
            - Resubmission required: Read the staff note, replace only what they ask for, and submit again.
            - Verified: You can now apply through [Services](/citizen/services).

            Need help? [Open a support ticket](/citizen/help-center/tickets/create).
            MARKDOWN,
        ],
        [
            'How to sign in to BarangayChain PH',
            'Use the email or mobile number you registered with.',
            false,
            <<<'MARKDOWN'
            1. Go to the [sign-in page](/login).
            2. Choose email or mobile number.
            3. Enter your contact and password.
            4. Complete the verification step, if asked.

            Staff can type their employee ID in the Email Address or Employee ID field. Forgot your password? Use [Forgot Password](/forgot-password).
            MARKDOWN,
        ],
        [
            'How to reset a forgotten password',
            'Get back into your account.',
            false,
            <<<'MARKDOWN'
            1. Open [Forgot Password](/forgot-password).
            2. Choose email or SMS.
            3. For email, open the reset link (check your spam folder too). For SMS, enter the code.
            4. Set a new password and sign in.

            Never share your reset link or code. If you can no longer use your email or number, contact the barangay office.
            MARKDOWN,
        ],
        [
            'How to update your profile',
            'Change your personal details.',
            false,
            <<<'MARKDOWN'
            1. Sign in and open [Profile](/citizen/profile).
            2. Update your contact or address details.
            3. Save, then open your profile again to check the change.

            If a detail is locked, or a certificate shows your old address, ask staff to correct it. Include the document reference number.
            MARKDOWN,
        ],
        [
            'Who can do what in the portal?',
            'Know who handles each task.',
            false,
            <<<'MARKDOWN'
            - Residents: Send and track requests, read messages, and get their documents.
            - Barangay staff: Review requests and talk with applicants, based on their permissions.
            - Administrators: Manage accounts and system settings. Approving requests and identities depends on their permissions.
            - Public verifiers: Check if a document is real, even without an account.
            MARKDOWN,
        ],
        [
            'How the portal handles your personal data',
            'Keep your personal information safe.',
            false,
            <<<'MARKDOWN'
            - Upload your ID only through Identity Verification.
            - Use your account to see your applications and tickets.
            - Public verification hides part of the owner’s name.

            For questions about your records, use the privacy request option in your profile. Never include passwords or verification codes.
            MARKDOWN,
        ],
        [
            'How to read notifications and reply to messages',
            'Read updates and reply to staff.',
            false,
            <<<'MARKDOWN'
            Open [Notifications](/citizen/notifications) to see updates.

            About an application: Open it in [Applications](/citizen/applications) and click View Ticket. If the ticket is closed, click Request Help to open a new one, or Ticket history to read old messages.

            General questions: [Open a support ticket](/citizen/help-center/tickets/create). Include the service, your reference number (if any), the message you saw, and the help you need.

            To reply to staff, go to [View my tickets](/citizen/help-center/tickets) and open the conversation while the ticket is open.
            MARKDOWN,
        ],
        [
            'How to use the portal on a phone or computer',
            'Use your account on any web browser.',
            false,
            <<<'MARKDOWN'
            Open the BarangayChain PH website in your browser and sign in. On a phone, use the menu to find Services, Applications, Help Center, or Documents. When uploading, choose a clear file from your device.

            You can also verify documents in your browser. Scan the QR code or enter the permit number on the verification page.
            MARKDOWN,
        ],
    ]],
];