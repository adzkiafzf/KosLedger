// SPDX-License-Identifier: MIT
pragma solidity ^0.8.24;

import "../src/PaymentHashRegistry.sol";

contract UnauthorizedRegistrar {
    function record(
        PaymentHashRegistry registry,
        bytes32 paymentRef,
        bytes32 payloadHash
    ) external {
        registry.recordPayment(paymentRef, payloadHash);
    }
}

contract PaymentHashRegistryTest {
    function testRecordsAndReadsHash() external {
        PaymentHashRegistry registry = new PaymentHashRegistry();
        bytes32 paymentRef = keccak256("payment-1");
        bytes32 payloadHash = sha256("canonical payload");

        registry.recordPayment(paymentRef, payloadHash);

        require(registry.isRecorded(paymentRef), "record should exist");
        require(
            registry.getPaymentHash(paymentRef) == payloadHash,
            "stored hash should match"
        );

        (bytes32 storedHash, uint64 recordedAt, bool exists) = registry
            .getPaymentRecord(paymentRef);
        require(exists, "payment record should exist");
        require(storedHash == payloadHash, "record hash should match");
        require(recordedAt > 0, "record timestamp should be set");
    }

    function testOnlyRegistrarCanWrite() external {
        PaymentHashRegistry registry = new PaymentHashRegistry();
        UnauthorizedRegistrar unauthorized = new UnauthorizedRegistrar();

        (bool success, ) = address(unauthorized).call(
            abi.encodeCall(
                UnauthorizedRegistrar.record,
                (registry, keccak256("payment-1"), sha256("payload"))
            )
        );

        require(!success, "non-registrar must be rejected");
    }

    function testCannotOverwriteHash() external {
        PaymentHashRegistry registry = new PaymentHashRegistry();
        bytes32 paymentRef = keccak256("payment-1");
        bytes32 firstHash = sha256("first payload");

        registry.recordPayment(paymentRef, firstHash);
        (bool success, ) = address(registry).call(
            abi.encodeCall(
                PaymentHashRegistry.recordPayment,
                (paymentRef, sha256("changed payload"))
            )
        );

        require(!success, "existing record must not be overwritten");
        require(
            registry.getPaymentHash(paymentRef) == firstHash,
            "original hash must remain"
        );
    }
}
