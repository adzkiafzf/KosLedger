// SPDX-License-Identifier: MIT
pragma solidity ^0.8.24;

contract PaymentHashRegistry {
    struct PaymentRecord {
        bytes32 payloadHash;
        uint64 recordedAt;
    }

    address public immutable registrar;
    mapping(bytes32 => PaymentRecord) private records;

    event PaymentHashRecorded(
        bytes32 indexed paymentRef,
        bytes32 indexed payloadHash,
        uint64 recordedAt
    );

    constructor() {
        registrar = msg.sender;
    }

    modifier onlyRegistrar() {
        require(msg.sender == registrar, "Only registrar");
        _;
    }

    function recordPayment(
        bytes32 paymentRef,
        bytes32 payloadHash
    ) external onlyRegistrar {
        require(paymentRef != bytes32(0), "Invalid payment reference");
        require(payloadHash != bytes32(0), "Invalid payload hash");
        require(records[paymentRef].payloadHash == bytes32(0), "Already recorded");

        uint64 recordedAt = uint64(block.timestamp);
        records[paymentRef] = PaymentRecord(payloadHash, recordedAt);
        emit PaymentHashRecorded(paymentRef, payloadHash, recordedAt);
    }

    function getPaymentHash(bytes32 paymentRef) external view returns (bytes32) {
        return records[paymentRef].payloadHash;
    }

    function getPaymentRecord(bytes32 paymentRef)
        external
        view
        returns (bytes32 payloadHash, uint64 recordedAt, bool exists)
    {
        PaymentRecord storage record = records[paymentRef];
        return (record.payloadHash, record.recordedAt, record.payloadHash != bytes32(0));
    }

    function isRecorded(bytes32 paymentRef) external view returns (bool) {
        return records[paymentRef].payloadHash != bytes32(0);
    }
}
