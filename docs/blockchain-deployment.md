# Blockchain deployment record

Public information only. This file contains **no keys and no secrets**.

Last checked 2026-12-13 (Asia/Manila)

## Deployment evidence

The Sepolia RPC returned a successful creation receipt. The address matches Laravel and the single active Sepolia registration in Supabase. Runtime bytecode matched the local Hardhat artifact exactly.

| Item | Value |
|---|---|
| Network | Ethereum Sepolia testnet |
| Chain ID | 11155111 |
| Contract | [0xc4b7b0828fabc1a797a2c99e6dab7a4140f8aaeb](https://sepolia.etherscan.io/address/0xc4b7b0828fabc1a797a2c99e6dab7a4140f8aaeb) |
| Deployment transaction | [0xfb04fa1a4441f3f241f4ef15a267a0099f36bd81a73f404060375de1ffdd70ac](https://sepolia.etherscan.io/tx/0xfb04fa1a4441f3f241f4ef15a267a0099f36bd81a73f404060375de1ffdd70ac) |
| Deployment block | 12203589 |
| Deployer and current owner | 0xC7dc19702AA48c0B2D000C33c4B343265B8FFF21 |
| Deployment time | 2026-11-24 15:55:36 UTC (23:55:36 Manila) |
| Public source verification | [Etherscan source tab](https://sepolia.etherscan.io/address/0xc4b7b0828fabc1a797a2c99e6dab7a4140f8aaeb#code) status unconfirmed |

The registry was unpaused. The configured issuer was authorized and had a positive test ETH balance. Recheck funding and permissions before future tests.

## Synthetic permit evidence — 2026-12-13

Laravel used a separate SQLite database and local PDF storage. The existing issuance and revocation jobs ran directly against Sepolia. Both receipts returned success on chain 11155111 at the registry above. Both events matched the Keccak-256 digest of the same synthetic UUID.

| Event | Block | Block time in Manila | Transaction |
|---|---:|---|---|
| DocumentIssued | 12326214 | 10:30:00 | [0x36d9f077ade870464f8d3eac1a5ac0d6571b70affbf035e2042bf280cea159c7](https://sepolia.etherscan.io/tx/0x36d9f077ade870464f8d3eac1a5ac0d6571b70affbf035e2042bf280cea159c7) |
| DocumentRevoked | 12326221 | 10:31:24 | [0x9ad1e722ffea56b91c0fb333fc66447a8bd0910d18d54a03c4757785271480e5](https://sepolia.etherscan.io/tx/0x9ad1e722ffea56b91c0fb333fc66447a8bd0910d18d54a03c4757785271480e5) |

The issuance event matched the original PDF SHA-256 digest `c3bb0e0370241ab2fb150c8399e5f5d3d0c8358f83158f10293b77b21fb4a9ca`. The verification service returned valid before revocation and revoked afterward. Appending a PDF comment made the copy invalid in both checks. The rendered admin ledger contained both transaction links. Receipts were verified through RPC. The explorer pages could not be independently opened.

The QR decoded from the rendered PDF matched the isolated verification URL for UUID `2108d0d5-6842-4897-ac2e-15ef6d35d830`. The local HTTP route showed valid and then revoked using database status. The original PDF check also queried Sepolia. The reserved beta.invalid host prevents public access to this sample. No hosted phone scan, live Supabase write, browser approval, or background worker was tested. The local revocation timestamp was set directly before invoking the revocation job.

Contract source in this repository: `blockchain/contracts/PermitRegistry.sol` (Solidity 0.8.24).

## Key custody and governance

- The constructor makes the deploying wallet the `owner` and initially enables it as an issuer. The current source supports a two-step ownership transfer: the owner calls `transferOwnership`, then the new owner calls `acceptOwnership`. Acceptance removes the previous owner's issuer permission. For production, transfer ownership to a multisig and separately authorize the backend issuer with `setIssuer`.
- Issuers can issue documents and revoke only documents they issued. The owner can revoke any document for emergency recovery. Store the issuer key only in an approved secrets manager or protected runtime secret store; never put it in Git, source code, screenshots, or client-side code.
- These protections are in the current source, not retroactively in an already deployed contract. Existing deployments are immutable; deploy and verify this source as a new version before relying on ownership transfer or issuer-scoped revocation.
- If an issuer key is lost or compromised, pause issuance, remove the issuer with `setIssuer`, and have the owner revoke affected records where needed. A revoked document cannot be un-revoked or issued again under the same document ID in this contract.
- If the owner key is lost before transferring ownership to a multisig, recovery still requires deploying a new registry and re-anchoring active documents. Once a multisig owns the registry, apply its documented signer-recovery process.

## Synchronize the application registry

The web dashboard reads deployment history. The configured network and contract select the issuance target, and a validated deployment row must match before the application can sign a new issuance.

### Render Docker service

In the service’s **Environment** settings, configure the selected network’s RPC endpoint, contract address and issuer key. Set the following three additional variables together and deploy the updated Docker image.

| Variable | Value |
|---|---|
| `BLOCKCHAIN_DEPLOY_TX` | Public transaction hash of the transaction that created the configured registry |
| `BLOCKCHAIN_DEPLOY_VERSION` | Your release label, for example `v2.0` |
| `BLOCKCHAIN_DEPLOY_OWNER` | Independently confirmed public address of the registry’s current owner |

Startup runs migrations by default, then runs the synchronization command before starting workers and the web server. Look for **Deployment validated and synchronized.** in the deploy logs. Synchronization reads the blockchain and records the verified deployment in the application database. Leaving the three values set repeats validation on startup. A partial configuration or failed validation stops that startup. Leaving all three blank skips automatic synchronization and preserves existing deployment records.

#### Render release checklist for synthetic testing

Use the existing Render service for development testing. The barangay beta has a [separate Hostinger procedure](hostinger-deployment.md).

1. Before pushing, check the linked branch and [Auto-Deploy setting](https://render.com/docs/deploys). Choose **Off** if the release needs to wait for manual review. Record the current deployed revision, back up the test database and private files, and confirm that a restore is possible. Check outstanding signed or submitted jobs before replacing workers. Keep the existing pending application untouched.
2. Review the actual commit contents. Include the health service, alert notification, RLS migration, shared review test helper and all three lockfiles. Keep local environment files, keys, test PDFs and database copies out of Git. Use a clean checkout for the build.
3. In Render, use Docker with the repository root and the default Dockerfile command. Leave the Hostinger build argument unset. Set the [HTTP health check](https://render.com/docs/health-checks) to `/up`. Check the settings below using the service's secret controls. [Save only](https://render.com/docs/configure-environment-variables) defers activation until the next deployment.

| Area | Review before the first start |
|---|---|
| App | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://barangaychainph.onrender.com`, `PERMIT_MODE=beta`, `APP_TIMEZONE=Asia/Manila`. Preserve the existing secret `APP_KEY` so encrypted records remain readable. Check trusted proxies, use secure encrypted session cookies and leave the cookie domain host-only. |
| PostgreSQL | `DB_CONNECTION=pgsql`, correct test-only `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Check that `DB_URL` does not override them. Prefer `DB_SSLMODE=verify-full` with `DB_SSLROOTCERT` pointing to the readable provider CA. Verify actual TLS connectivity and application role access. |
| Migration decision | `RUN_MIGRATIONS` defaults to `true`, running `php artisan migrate --force` at startup. Review `php artisan migrate:status` and approve pending changes first. Use `false` for separately managed migrations and apply them before enabling traffic. This switch does not disable registry synchronization or jobs. |
| Sessions and jobs | `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=150`. Check that all backing tables exist and any connection overrides point to the same test project. Keep `PRIVACY_RETENTION_ENABLED=false` and `DEACTIVATED_ACCOUNT_PURGE_ENABLED=false` for this run. |
| Storage and messaging | Configure the test project's `SUPABASE_S3_ENDPOINT`, `SUPABASE_S3_REGION`, private `SUPABASE_S3_BUCKET`, `SUPABASE_S3_KEY` and `SUPABASE_S3_SECRET`. Check private downloads with authorized and unauthorized accounts. Use a mail sandbox and controlled SMS recipients. Review CAPTCHA and OAuth domain settings if enabled. |
| Blockchain | `BLOCKCHAIN_NETWORK=sepolia`, `BLOCKCHAIN_MAINNET_WRITES_ENABLED=false`, `BLOCKCHAIN_NODE_PATH=/usr/local/bin/node`. Set `BLOCKCHAIN_SEPOLIA_RPC_URL`, `BLOCKCHAIN_SEPOLIA_CONTRACT` and `BLOCKCHAIN_SEPOLIA_ISSUER_KEY`. Omit empty named overrides when relying on the legacy variables. Use an authorized test-only issuer. Keep owner and Mainnet signing keys off the service. Review the three deployment variables above together. |

4. Deploy the reviewed revision manually when ready. Confirm its commit ID, startup logs and HTTPS health response. Run `php artisan security:check-rls` on the target through an authorized service shell or equivalent release job. Check both private request tables, sequences and effective grants. Stop if any check fails. A healthy web endpoint alone cannot confirm the worker, scheduler or database access.
5. Sign in as a test administrator. Confirm the beta banner, chain 11155111, registry address, recording state, balance, issuer authorization, and recent worker and scheduler signals. Inspect failed jobs and perform the fresh synthetic demo below. If using a [free web service](https://render.com/docs/free), idle spin-down interrupts the bundled worker and scheduler. The Render image also lacks PCNTL for worker timeout enforcement. Use the dedicated Hostinger processes for continuous beta operation.
6. If verification fails, pause testing, preserve logs and transaction references, and reconcile submitted receipts before retrying. Restore a compatible reviewed image with beta mode intact. A code rollback cannot undo blockchain events or database changes. Keep the RLS protections in place.

#### Manual push review

After making your local commit and before pushing, run these read-only checks from the repository root. Confirm the branch matches the Render service. Compare with the actual deployed revision if it differs from the local `origin/main` reference.

```powershell
git status --short --branch --untracked-files=all
git log --oneline origin/main..HEAD
git diff --check origin/main HEAD
git diff --name-status origin/main HEAD
git ls-tree -r --name-only HEAD -- app/Notifications/BlockchainHealthAlert.php app/Services/BlockchainHealthService.php database/migrations/2026_12_13_000001_secure_data_subject_requests_and_permit_revisions.php tests/Concerns/StartsPermitReview.php composer.lock package-lock.json blockchain/package-lock.json
git rev-parse HEAD
```

Expect seven paths from `git ls-tree`. Stop if any are missing, intended edits remain outside the commit, or the diff includes unexpected changes. Review the dashboard date and sort controls in `resources/views/admin/dashboard/partials/recent.blade.php`. Record the final SHA and test that revision before deploying.

The PostgreSQL migration enables RLS and revokes table and sequence access from PUBLIC and existing anon and authenticated roles. Check the Laravel database role can still perform its authorized work. The migration deliberately leaves protections in place on rollback.

Run `npm audit --prefix blockchain` and `npm audit --prefix blockchain --omit=dev` separately. Docker installs development packages for Hardhat compilation before pruning them. Build only reviewed sources with no signing secrets available during compilation. Review major dependency changes separately and rerun contract tests and both image builds before accepting them.

### Manual synchronization

1. Apply the Laravel migrations. Keep the existing deployment and permit rows.
2. Supply the selected network's RPC endpoint, registry address and issuer key through the application's secret configuration. Refresh cached configuration and restart long-running workers after changing these settings.
3. Make the Hardhat artifact from the reviewed deployment build available at `blockchain/artifacts/contracts/PermitRegistry.sol/PermitRegistry.json`. Runtime bytecode must match exactly, including compiler metadata.
4. Obtain the contract creation transaction and independently confirm the expected current owner. Run the command below with those public values. The version is a maintainer-supplied release label. Synchronization reads the chain and updates local deployment history.

```sh
php artisan blockchain:sync-deployment <creation-transaction-hash> <release-version> <expected-owner-address>
```

Use a shared atomic-lock cache and an asynchronous queue in production. Keep the application encryption key available to workers. Interrupted submissions reuse the encrypted signed transaction. A low balance, a missing artifact, an incompatible historical registry, or a configuration mismatch requires maintainer attention. Drain outstanding transactions before changing the network, registry, or signer. Historical verification uses the original anchor. An independently controlled owner can authorize an operational issuer with the existing Solidity interface. Dashboard pause and resume require the configured signer to own the registry. For multisig ownership, use the owner's approved transaction process, refresh status and retry eligible held permits.

## Read-only deployment check

Set `RPC_URL`, `REGISTRY_ADDRESS`, and `ISSUER_ADDRESS` in the process environment, then run `npm run check-deployment` from the `blockchain` folder. The checker reads the configured address, verifies contract code, and reads the chain ID, owner, and configured issuer's authorization. It never sends a transaction and redacts RPC URLs from errors.

## Phase 4C panel demonstration evidence

On 2026-12-13 a read-only replay against Ethereum Sepolia confirmed chain ID 11155111 and an exact match between `eth_getCode` and the local PermitRegistry runtime. Both transaction receipts above had status 1, the expected registry destination and matching event emitter. Both events identified the Keccak-256 digest of the synthetic UUID above. The issuance event contained the documented PDF digest.

To reproduce, call the registry's `verify(bytes32,bytes32)` with the UUID digest and the indicated SHA-256 value using `eth_call` at each block. Historical calls need an RPC provider that retains those states. The all-zero input is a negative control. The replay used the recorded digest without recreating the PDF.

| Sepolia block | Digest input | Observed result |
|---|---|---|
| 12326214 | Original | Valid (1) |
| 12326214 | 32 zero bytes | Mismatch (3) |
| 12326221 | Original | Revoked (2) |
| Latest at replay | Original | Revoked (2) |

Show the issuance and revocation receipts together. The sample remains revoked, so use the historical call for its earlier valid state. A QR scan looks up the application record. Uploading the original PDF checks file integrity and requests blockchain verification. A copied QR alone cannot authenticate a file.

For the paper, describe the implementation as **blockchain-enabled permit issuance and verification tested on Ethereum Sepolia**. Report the 114 Laravel tests (831 assertions) and 33 local Hardhat tests separately from the live read-only replay. Local tests cover approval, duplicate prevention, altered files, receipt recovery and retries. They do not establish hosted availability, production readiness or user acceptance.

## Phase 5B — Fresh beta permit, 13 December 2026

Laravel issued synthetic clearance `PERMIT-BETA-20261213-Q9QALCZP` in a separate SQLite database with local file storage, array mail and a dedicated database queue. The one-page PDF contained the beta-only warning, watermark and footer. Its SHA-256 was `5180963c12e3094c5d162137c4fd55b86630e2a3bb86fef9d9591b715f0a6b47`. The embedded QR decoded to `https://beta.invalid/verify?ref=881b60e4-3269-47a7-86ca-8d92b51a3e66`.

| Event | Sepolia block | Manila time | Receipt |
|---|---:|---|---|
| DocumentIssued | 12327600 | 15:21:36 | [Successful issuance](https://sepolia.etherscan.io/tx/0x8228430ac5f4874f94d1c5addbf71c75fffaab4d2243b4f688df14d50c8f7168) |
| DocumentRevoked | 12327604 | 15:22:48 | [Successful revocation](https://sepolia.etherscan.io/tx/0x22fbe21e0060895b9d3249c89e35d2f0520803924d89a3a20a7a1cbd71e2ae87) |

Read-only RPC checks confirmed the deployed bytecode, both receipts, registry event addresses, UUID digest and issued file hash. The contract returned Valid for the original digest and Mismatch for a zero digest at issuance. At revocation both returned Revoked because the contract checks revocation first.

| Laravel check | Before revocation | After revocation |
|---|---|---|
| QR lookup through the isolated HTTP kernel | HTTP 200 Valid | HTTP 200 Revoked |
| Original PDF through PermitVerification | Valid | Revoked |
| Copy with an appended PDF comment | Invalid | Invalid |

The application checks file integrity before blockchain status. The admin ledger showed Revoked with both explorer links. This run exercised DocumentIssuer directly, with a synthetic request set to processing. Reissue created a local replacement. Only the original was anchored and revoked. One worker invocation processed each queued job, leaving zero pending and zero failed jobs. The reserved hostname keeps this sample offline. Browser approval, physical scanning and continuous hosted worker operation remain separate checks.

## Live end-to-end demo checklist

Use a fresh synthetic application on the intended beta host. Capture redacted screenshots with the environment, Manila timestamp and transaction references. Keep this checklist separate from the historical replay.

- [ ] Use a controlled test account with synthetic details and sandboxed notifications. Submit a new request with a unique test label. Record its request ID. Leave the existing pending application untouched.
- [ ] Match the ID and label in the admin portal. Start review and approve only that request once. If the response is uncertain, check its status and ledger before trying again.
- [ ] Confirm the issued number starts with `PERMIT-BETA-` and the PDF shows the beta watermark and the warning that it is invalid for official transactions. Stop if any safeguard is missing.
- [ ] Confirm the queue worker processed the blockchain recording job.
- [ ] Open the recorded transaction on Sepolia Etherscan and capture its successful status.
- [ ] Open the issued document's QR verification page and capture the valid result.
- [ ] Scan from a phone and confirm the QR opens the correct HTTPS beta domain. Upload the original PDF and capture blockchain verification. Upload a modified copy and capture rejection.
- [ ] In the test citizen's documents, match the original number and select **Request Reissue** once eligible. Use a synthetic reason and record the new request ID. If the action is unavailable, check confirmation and eligibility before proceeding.
- [ ] Review and approve only that linked reissue as an authorized reviewer. Wait for the replacement recording and the original revocation jobs. Check the replacement PDF for beta markings and verify its QR and PDF as valid.
- [ ] Recheck the original QR and original PDF for revocation. Capture three successful Sepolia receipts for original issuance, replacement issuance and original revocation. The replacement remains active. For an uncertain submission, check its existing receipt before any retry.

## What is stored on the blockchain

For each issued permit, the contract stores an opaque document ID (a hash of the document's UUID), the PDF's SHA-256 hash, the issuer address, the issue time, and the revocation time. **No names, addresses or other personal data are on the blockchain.**

## How anyone can check this

You do not need an account on the explorer to view public addresses or transactions.

1. **See the transactions.** Open the verified contract link from the checklist above. Each permit issued appears as a transaction to this contract. Open one: the status should be **Success**, **To** should be the contract address, and **From** should be an authorized issuer.
2. **Start from the ledger.** The admin Blockchain Ledger page lists every recorded permit with a link to its transaction on the explorer.
3. **Compare a PDF with the blockchain.** Take a permit's document UUID (the last part of its QR link, `/verify/permit/<uuid>`) and, from the `blockchain` folder, run:

   ```
   node scripts/registry-cli.js get <document-uuid>
   ```

   It prints what the blockchain itself holds, including `fileHash`. Then calculate the PDF's hash:

   ```
   Get-FileHash .\permit.pdf -Algorithm SHA256
   ```

   If the two hashes are the same (ignoring capital letters and the `0x` prefix), the blockchain holds the fingerprint of exactly that PDF. The configured `REGISTRY_ADDRESS` and `RPC_URL` must point to the same deployment used by the live site.
4. **Tamper check.** Change one byte of a stored PDF: the public QR page shows **Invalid**, because the file's hash no longer matches.

## What this does not prove

This is a demo intended for a **test network**. Until the evidence checklist and live demo are completed, this document does not prove which contract is currently deployed. A test network does not show production readiness: there are no real citizens or real funds, the constructor initially assigns both owner and issuer to the deployer, and the contract has not been independently reviewed.

## Cutover from Sepolia to Ethereum Mainnet

Keep the application on `BLOCKCHAIN_NETWORK=sepolia` with
`BLOCKCHAIN_MAINNET_WRITES_ENABLED=false` while preparing the deployment.
Mainnet is chain ID 1 and Sepolia is chain ID 11155111.

1. Inventory pending and recorded blockchain rows. Confirm that legacy `live`
   and blank network values refer to Sepolia. Check existing contracts against
   the corresponding transaction receipts. For older rows with a blank contract,
   the app uses the configured Sepolia registry. Backfill any exceptions from
   verified receipts before switching, and keep the historical RPC and relevant
   issuer credentials available for verification and revocation.
2. Rehearse issuance, verification, recovery after a worker interruption, and
   revocation on Sepolia. Review the Solidity contract and the decision to
   publish permit fingerprints on Mainnet before anchoring production permits.
3. From the `blockchain` directory, load `MAINNET_RPC_URL` and
   `MAINNET_DEPLOYER_KEY` from the deployment secret store. For the approved
   deployment only, set `ALLOW_MAINNET_DEPLOY=1` in the process environment and
   run `npx hardhat run scripts/deploy.js --network mainnet`. Record the address,
   receipt, block, and verified source. Clear the deployment opt-in afterward.
4. Transfer ownership to the production multisig and accept the transfer from
   the multisig. Authorize and fund a separate backend issuer. Manage pause and
   unpause through the multisig. Run `npm run check-deployment` with
   `EXPECTED_CHAIN_ID=1`, `EXPECTED_OWNER` set to the multisig,
   and `RPC_URL`, `REGISTRY_ADDRESS`, and `ISSUER_ADDRESS` set to the
   production values. This check sends no transaction. Verify the multisig
   signer set and threshold independently.
5. Configure `BLOCKCHAIN_MAINNET_CONTRACT`, `BLOCKCHAIN_MAINNET_RPC_URL`, and
   `BLOCKCHAIN_MAINNET_ISSUER_KEY` in the application. Keep the Sepolia
   settings. Pause permit approvals and drain the blockchain queue during the
   switch. Set `BLOCKCHAIN_NETWORK=mainnet` and
   `BLOCKCHAIN_MAINNET_WRITES_ENABLED=true`, refresh cached config, and restart
   the web and queue processes together. Use one writing worker per signer and
   a queue visibility or retry timeout greater than the 120-second job timeout.
6. Synchronize the configured Mainnet registry using the maintainer command above.
   With explicit approval, issue a controlled permit and confirm its Mainnet receipt, QR result, ledger link, and revocation. Check an existing Sepolia QR and ledger link. Monitor
   failed jobs, RPC errors, and issuer balance before reopening approvals.

Each permit keeps its original network and registry. Switching the default
changes where new permits are anchored. Existing Sepolia transactions stay on
Sepolia. If a permit needs a Mainnet anchor, use the permit reissue workflow
after the switch to create a new version, then verify both the new anchor and
the old permit's revocation.

To roll back new issuance, pause approvals, drain or reconcile jobs, switch the
default back to Sepolia, refresh cached config, and restart workers. Retain both
network profiles. Pending jobs keep their original target, and Mainnet permits
continue to use Mainnet. Turning off Mainnet writes also suspends pending
Mainnet issuance and on-chain revocations until writes are re-enabled.
