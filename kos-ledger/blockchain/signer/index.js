import 'dotenv/config';
import express from 'express';
import { ethers } from 'ethers';

const {
  ETHEREUM_RPC_URL,
  ETHEREUM_CONTRACT_ADDRESS,
  ETHEREUM_PRIVATE_KEY,
  SIGNER_TOKEN,
  PORT = '3001',
} = process.env;

if (!ETHEREUM_RPC_URL || !ETHEREUM_CONTRACT_ADDRESS || !ETHEREUM_PRIVATE_KEY || !SIGNER_TOKEN) {
  console.error('[ERROR] Variabel environment belum lengkap. Cek .env');
  console.error('        Butuh: ETHEREUM_RPC_URL, ETHEREUM_CONTRACT_ADDRESS, ETHEREUM_PRIVATE_KEY, SIGNER_TOKEN');
  process.exit(1);
}

const CONTRACT_ABI = [
  'function recordPayment(bytes32 paymentRef, bytes32 payloadHash) external',
  'function getPaymentHash(bytes32 paymentRef) external view returns (bytes32)',
  'function getPaymentRecord(bytes32 paymentRef) external view returns (bytes32 payloadHash, uint64 recordedAt, bool exists)',
  'function isRecorded(bytes32 paymentRef) external view returns (bool)',
  'event PaymentHashRecorded(bytes32 indexed paymentRef, bytes32 indexed payloadHash, uint64 recordedAt)',
];

const provider = new ethers.JsonRpcProvider(ETHEREUM_RPC_URL);
const wallet   = new ethers.Wallet(ETHEREUM_PRIVATE_KEY, provider);
const contract = new ethers.Contract(ETHEREUM_CONTRACT_ADDRESS, CONTRACT_ABI, wallet);
const rpcHost  = new URL(ETHEREUM_RPC_URL).host;

function safeErrorMessage(err) {
  const message = String(err?.shortMessage || err?.message || err);
  return message.replace(ETHEREUM_RPC_URL, '[RPC endpoint]');
}

async function safeQueryEvents(filter) {
  try {
    const latestBlock = await provider.getBlockNumber();
    const fromBlock = Math.max(0, latestBlock - 9);
    return await contract.queryFilter(filter, fromBlock, latestBlock);
  } catch (err) {
    console.warn('[WARN] queryFilter dilewati:', safeErrorMessage(err));
    return [];
  }
}

console.log(`[INFO] Signer address : ${wallet.address}`);
console.log(`[INFO] Contract       : ${ETHEREUM_CONTRACT_ADDRESS}`);
console.log(`[INFO] RPC host       : ${rpcHost}`);

const app = express();
app.use(express.json());

app.get('/health', (_req, res) => {
  res.json({ status: 'ok', signer: wallet.address, contract: ETHEREUM_CONTRACT_ADDRESS });
});

function authGuard(req, res, next) {
  const header = req.headers.authorization || '';
  const token  = header.startsWith('Bearer ') ? header.slice(7) : '';

  if (token !== SIGNER_TOKEN) {
    return res.status(401).json({ error: 'Unauthorized' });
  }
  next();
}

app.use(authGuard);

function isValidBytes32(value) {
  return typeof value === 'string' && /^0x[a-fA-F0-9]{64}$/.test(value);
}

app.get('/is-recorded', async (req, res) => {
  try {
    const { payment_ref } = req.query;
    if (!isValidBytes32(payment_ref)) {
      return res.status(400).json({ error: 'payment_ref harus berupa bytes32 hex (0x + 64 karakter).' });
    }

    const recorded = await contract.isRecorded(payment_ref);

    const result = { is_recorded: recorded };

    if (recorded) {
      const filter = contract.filters.PaymentHashRecorded(payment_ref);
      const events = await safeQueryEvents(filter);
      if (events.length > 0) {
        result.tx_hash = events[0].transactionHash;
      }
    }

    console.log(`[INFO] is-recorded ${payment_ref} -> ${recorded}`);
    return res.json(result);
  } catch (err) {
    console.error('[ERROR] is-recorded error:', safeErrorMessage(err));
    return res.status(500).json({ error: safeErrorMessage(err) });
  }
});

app.post('/record', async (req, res) => {
  try {
    const { payment_ref, payload_hash } = req.body;

    if (!isValidBytes32(payment_ref)) {
      return res.status(400).json({ error: 'payment_ref harus berupa bytes32 hex.' });
    }
    if (!isValidBytes32(payload_hash)) {
      return res.status(400).json({ error: 'payload_hash harus berupa bytes32 hex.' });
    }

    const alreadyRecorded = await contract.isRecorded(payment_ref);
    if (alreadyRecorded) {
      const filter = contract.filters.PaymentHashRecorded(payment_ref);
      const events = await safeQueryEvents(filter);
      const txHash = events.length > 0 ? events[0].transactionHash : null;

      console.log(`[WARN] record: ${payment_ref} sudah tercatat sebelumnya.`);
      return res.json({ tx_hash: txHash, already_recorded: true });
    }

    console.log(`[INFO] record: mengirim transaksi untuk ${payment_ref}...`);
    const tx = await contract.recordPayment(payment_ref, payload_hash);

    console.log(`[INFO] record: menunggu konfirmasi tx ${tx.hash}...`);
    const receipt = await tx.wait(1);

    if (receipt.status !== 1) {
      throw new Error(`Transaksi gagal (reverted). tx_hash: ${tx.hash}`);
    }

    console.log(`[OK] record: berhasil! tx_hash = ${tx.hash}`);
    return res.json({ tx_hash: tx.hash });
  } catch (err) {
    console.error('[ERROR] record error:', safeErrorMessage(err));
    return res.status(500).json({ error: safeErrorMessage(err) });
  }
});

app.get('/verify', async (req, res) => {
  try {
    const { payment_ref } = req.query;
    if (!isValidBytes32(payment_ref)) {
      return res.status(400).json({ error: 'payment_ref harus berupa bytes32 hex.' });
    }

    const [payloadHash, recordedAt, exists] = await contract.getPaymentRecord(payment_ref);

    if (!exists) {
      console.log(`[INFO] verify: ${payment_ref} belum tercatat.`);
      return res.json({ is_recorded: false, payload_hash: null, tx_hash: null });
    }

    const filter = contract.filters.PaymentHashRecorded(payment_ref);
    const events = await safeQueryEvents(filter);
    const txHash = events.length > 0 ? events[0].transactionHash : null;

    console.log(`[INFO] verify: ${payment_ref} -> hash=${payloadHash}`);
    return res.json({
      is_recorded: true,
      payload_hash: payloadHash,
      tx_hash: txHash,
      recorded_at: Number(recordedAt),
    });
  } catch (err) {
    console.error('[ERROR] verify error:', safeErrorMessage(err));
    return res.status(500).json({ error: safeErrorMessage(err) });
  }
});

app.listen(Number(PORT), () => {
  console.log(`\n[OK] Signer service berjalan di http://localhost:${PORT}`);
  console.log(`    Endpoints:`);
  console.log(`    GET  /health  (tanpa auth)`);
  console.log(`    GET  /is-recorded?payment_ref=0x…`);
  console.log(`    POST /record  { payment_ref, payload_hash }`);
  console.log(`    GET  /verify?payment_ref=0x…\n`);
});
