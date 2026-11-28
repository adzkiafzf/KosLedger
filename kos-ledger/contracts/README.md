# Sepolia payment hash registry

The contract stores only a pseudonymous `paymentRef`, a SHA-256 `payloadHash`,
and its recording timestamp. The deployer is the sole registrar; records cannot
be overwritten. Payment status and personal information remain in KosLedger's
database.

The contract exposes `recordPayment(bytes32,bytes32)`,
`getPaymentHash(bytes32)`, `getPaymentRecord(bytes32)`, and
`isRecorded(bytes32)`. Successful writes emit `PaymentHashRecorded` with the
reference, payload hash, and block timestamp.

## Contract checks

Install Foundry, then run from this directory:

```sh
forge test
```

The tests cover recording and reading hashes, rejecting writes from another
address, and preventing an existing record from being changed.

## Deploy

Use Sepolia test ETH and an encrypted Foundry keystore. Import the deployer
account locally with `cast wallet import kosledger-sepolia`; do not put its
private key in this repository or in the Laravel environment.

```sh
forge create src/PaymentHashRegistry.sol:PaymentHashRegistry \
  --account kosledger-sepolia \
  --sender "$ETHEREUM_SIGNER_ADDRESS" \
  --rpc-url "$ETHEREUM_RPC_URL" \
  --broadcast
```

The deploying address becomes the contract's immutable registrar and must match
the account configured in the signer service. Save the deployed address as
`ETHEREUM_CONTRACT_ADDRESS`.

## Signer service

The Laravel queue worker calls the signer service at `ETHEREUM_SIGNER_URL`.
Configure the service with `ETHEREUM_RPC_URL`, `ETHEREUM_CONTRACT_ADDRESS`,
`ETHEREUM_PRIVATE_KEY` (the registrar key), and `ETHEREUM_SIGNER_TOKEN`.
Configure Laravel with the same RPC URL, contract address, signer URL, and
signer token. Never expose the signer service publicly; its bearer token is
required on every route.

The signer service implementation is not part of this repository; it must
implement the routes below before end-to-end Sepolia recording and verification
can run.

The internal API is:

* `GET /is-recorded?payment_ref=0x…` returns `is_recorded` and, when available,
  `tx_hash`.
* `POST /record` accepts `payment_ref` and `payload_hash`, waits for a successful
  receipt, then returns `tx_hash`.
* `GET /verify?payment_ref=0x…` returns `is_recorded`, `payload_hash`, and
  optionally `tx_hash`; the hash must be read from `getPaymentRecord` on the
  deployed contract.

All three routes require `Authorization: Bearer <ETHEREUM_SIGNER_TOKEN>`.
Laravel verifies both its locally stored digest and the recomputed payment
digest against the hash returned by `/verify`.
