// SPDX-License-Identifier: MIT
pragma solidity >=0.8.20 <0.10.0;

// saves the hash of every issued barangay document
// no personal data is saved, only the document id and the file hash
contract PermitRegistry {

    //--------types----------------

    // result when we verify a document
    enum Status {
        NotFound, // document id was never issued
        Valid, // document is real and the hash is the same
        Revoked, // document was cancelled
        Mismatch // document exists but the hash is different
    }

    // info saved for each document
    struct Record {
        bytes32 fileHash; // hash of the file
        address issuer; // who issued it
        uint64 issuedAt; // time it was issued
        uint64 revokedAt; // time it was revoked (0 = not revoked)
        bool exists; // true if the document was issued
    }

    //--------variables----------------

    address public owner; // main admin
    address public pendingOwner; // new owner waiting to accept
    bool public paused; // if true, no new documents can be issued
    mapping(address => bool) public isIssuer; // who can issue documents
    mapping(bytes32 => Record) private records; // documents by document id
    mapping(bytes32 => uint32) public documentVersion; // version of each document
    mapping(bytes32 => bytes32) public documentFieldsHash; // fields hash of each document

    //--------events----------------

    // owner transfer events
    event OwnershipTransferStarted(
        address indexed owner,
        address indexed pendingOwner
    );
    event OwnershipTransferCancelled(
        address indexed owner,
        address indexed pendingOwner
    );
    event OwnershipTransferred(
        address indexed previousOwner,
        address indexed newOwner
    );

    // admin events
    event IssuerChanged(address indexed account, bool allowed);
    event PauseChanged(bool paused, address indexed by);

    // document events
    event DocumentIssued(
        bytes32 indexed documentId,
        bytes32 fileHash,
        address indexed issuer,
        uint64 issuedAt
    );
    event DocumentRevoked(
        bytes32 indexed documentId,
        address indexed revokedBy,
        uint64 revokedAt
    );

    //--------errors----------------

    // not allowed errors
    error NotOwner();
    error NotIssuer();
    error NotDocumentIssuer();
    error NotPendingOwner();

    // wrong input errors
    error ZeroAddress();
    error SameOwner();
    error EmptyHash();
    error ZeroDocumentId();
    error ZeroVersion();

    // wrong state errors
    error ContractPaused();
    error AlreadyIssued();
    error DocumentNotFound();
    error AlreadyRevoked();

    //--------modifiers----------------

    // only the owner can call
    modifier onlyOwner() {
        if (msg.sender != owner) revert NotOwner();
        _;
    }

    // only issuers can call
    modifier onlyIssuer() {
        if (!isIssuer[msg.sender]) revert NotIssuer();
        _;
    }

    // blocks the function when paused
    modifier whenNotPaused() {
        if (paused) revert ContractPaused();
        _;
    }

    //--------constructor----------------

    // runs once when deployed
    // the deployer becomes the owner and an issuer
    constructor() {
        owner = msg.sender;
        isIssuer[msg.sender] = true;
        emit OwnershipTransferred(address(0), msg.sender);
        emit IssuerChanged(msg.sender, true);
    }

    //--------ownership----------------

    // step 1: owner picks the new owner
    function transferOwnership(address newOwner) external onlyOwner {
        // new owner cant be empty
        if (newOwner == address(0)) revert ZeroAddress();
        // new owner cant be the same as the current owner
        if (newOwner == owner) revert SameOwner();

        pendingOwner = newOwner;
        emit OwnershipTransferStarted(owner, newOwner);
    }

    // owner cancels the transfer before it is accepted
    function cancelOwnershipTransfer() external onlyOwner {
        address cancelledOwner = pendingOwner;
        pendingOwner = address(0);
        emit OwnershipTransferCancelled(owner, cancelledOwner);
    }

    // step 2: new owner accepts, old owner loses issuer permission
    function acceptOwnership() external {
        // only the picked address can accept
        if (msg.sender != pendingOwner) revert NotPendingOwner();

        address previousOwner = owner;
        owner = msg.sender;
        pendingOwner = address(0);

        // remove issuer permission of the old owner
        if (isIssuer[previousOwner]) {
            isIssuer[previousOwner] = false;
            emit IssuerChanged(previousOwner, false);
        }

        emit OwnershipTransferred(previousOwner, msg.sender);
    }

    //--------admin----------------

    // owner adds or removes an issuer
    function setIssuer(address account, bool allowed) external onlyOwner {
        if (account == address(0)) revert ZeroAddress();

        isIssuer[account] = allowed;
        emit IssuerChanged(account, allowed);
    }

    // emergency switch, when paused no new documents can be issued
    // revoke, verify and reading still work
    function setPaused(bool state) external onlyOwner {
        paused = state;
        emit PauseChanged(state, msg.sender);
    }

    //--------issue----------------

    // save a new document (one document id can only be used once)
    function issue(
        bytes32 documentId,
        bytes32 fileHash
    ) external onlyIssuer whenNotPaused {
        _issue(documentId, fileHash);
    }

    // same as issue, also saves the version and fields hash
    function issueVersioned(
        bytes32 documentId,
        bytes32 fileHash,
        uint32 version,
        bytes32 fieldsHash
    ) external onlyIssuer whenNotPaused {
        // version and fields hash cant be empty
        if (version == 0) revert ZeroVersion();
        if (fieldsHash == bytes32(0)) revert EmptyHash();

        _issue(documentId, fileHash);
        documentVersion[documentId] = version;
        documentFieldsHash[documentId] = fieldsHash;
    }

    // main issue code, used by issue and issueVersioned
    function _issue(bytes32 documentId, bytes32 fileHash) private {
        // id and hash cant be empty
        if (documentId == bytes32(0)) revert ZeroDocumentId();
        if (fileHash == bytes32(0)) revert EmptyHash();

        // check if the id was already used
        Record storage r = records[documentId];
        if (r.exists) revert AlreadyIssued();

        // save the document info
        r.fileHash = fileHash;
        r.issuer = msg.sender;
        r.issuedAt = uint64(block.timestamp);
        r.exists = true;

        emit DocumentIssued(documentId, fileHash, msg.sender, r.issuedAt);
    }

    //--------revoke----------------

    // cancel a document (cant be undone)
    function revoke(bytes32 documentId) external {
        // caller must be the owner or an issuer
        if (msg.sender != owner && !isIssuer[msg.sender]) revert NotIssuer();

        Record storage r = records[documentId];
        // document must exist
        if (!r.exists) revert DocumentNotFound();
        // must not be revoked already
        if (r.revokedAt != 0) revert AlreadyRevoked();

        // owner can revoke any document
        // issuer can only revoke their own documents
        if (msg.sender != owner && msg.sender != r.issuer)
            revert NotDocumentIssuer();

        // save the time it was revoked
        r.revokedAt = uint64(block.timestamp);

        emit DocumentRevoked(documentId, msg.sender, r.revokedAt);
    }

    //--------verify----------------

    // compare a file hash with the saved hash
    // revoked is checked first, so revoked documents always show as revoked
    function verify(
        bytes32 documentId,
        bytes32 fileHash
    ) external view returns (Status) {
        Record storage r = records[documentId];

        // never issued
        if (!r.exists) return Status.NotFound;
        // was cancelled
        if (r.revokedAt != 0) return Status.Revoked;
        // hash is different
        if (r.fileHash != fileHash) return Status.Mismatch;

        // everything is ok
        return Status.Valid;
    }

    //--------read data----------------

    // get the saved info of a document
    function getRecord(
        bytes32 documentId
    )
        external
        view
        returns (
            bool exists,
            bytes32 fileHash,
            address issuer,
            uint64 issuedAt,
            uint64 revokedAt
        )
    {
        Record storage r = records[documentId];
        return (r.exists, r.fileHash, r.issuer, r.issuedAt, r.revokedAt);
    }

    // get the saved info plus version and fields hash
    function getVersionedRecord(
        bytes32 documentId
    )
        external
        view
        returns (
            bool exists,
            bytes32 fileHash,
            uint64 revokedAt,
            uint32 version,
            bytes32 fieldsHash
        )
    {
        Record storage r = records[documentId];
        return (
            r.exists,
            r.fileHash,
            r.revokedAt,
            documentVersion[documentId],
            documentFieldsHash[documentId]
        );
    }
}