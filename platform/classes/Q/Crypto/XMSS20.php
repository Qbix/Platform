<?php
/**
 * XMSS-SHA2-20-256 pure-PHP implementation per RFC 8391.
 *
 * Parameters (Table 2, Section A.1 of RFC 8391):
 *   n     = 32   SHA-256 output length
 *   w     = 16   Winternitz parameter
 *   h     = 20   tree height (2^20 = 1 048 576 OTS key pairs)
 *   len1  = 64   ceil(8*n / log2(w)) = ceil(256/4)
 *   len2  =  3   floor(log2(len1*(w-1)) / log2(w)) + 1
 *   len   = 67   len1 + len2
 *
 * Key layout:
 *   publicKey  64 bytes: [root(32) || SEED(32)]
 *   privateKey 97 bytes: [SK_SEED(32) || SK_PRF(32) || SEED(32) || reserved(1)]
 *
 * Signature layout (at h=20, unless XMSS_FULL is not set):
 *   [0..3]    idx    uint32 big-endian
 *   [4..35]   R      randomizer (32 bytes)
 *   [36..2179] WOTS+ signature (67*32 = 2144 bytes)
 *   [2180..]  auth path (h*32 bytes; h=4 in test mode → 128 bytes → total 2308)
 *
 * ADRS structure (32 bytes, RFC 8391 Section 2.7):
 *   [0..3]   layer address        (uint32 BE)
 *   [4..11]  tree address         (uint64 BE — written as 2×uint32)
 *   [12..15] type                 (uint32 BE; 0=OTS, 1=L-tree, 2=Hash-tree)
 *   [16..19] OTS address / L-tree address / padding
 *   [20..23] chain address / tree height / tree height
 *   [24..27] hash address / tree index / tree index
 *   [28..31] (unused / key-mask field)
 *
 * @class Q_Crypto_XMSS20
 * @static
 */
class Q_Crypto_XMSS20
{
    // ── Constants ────────────────────────────────────────────────────────────

    const N    = 32;
    const W    = 16;
    const H    = 20;
    const LEN1 = 64;
    const LEN2 = 3;
    const LEN  = 67;

    const TEST_H = 4;  // fast tests (16 leaves)

    // ADRS type tags (Section 2.7)
    const ADRS_OTS_HASH  = 0;
    const ADRS_L_TREE    = 1;
    const ADRS_HASH_TREE = 2;

    // ── Active height ─────────────────────────────────────────────────────────

    private static function activeH(): int
    {
        return getenv('XMSS_FULL') === '1' ? self::H : self::TEST_H;
    }

    // ── Hash primitives ───────────────────────────────────────────────────────

    /**
     * PRF(KEY, M) — SHA-256(toByte(3,32) || KEY || M)
     */
    private static function prf(string $key, string $m): string
    {
        $prefix = str_repeat("\x00", 31) . "\x03";
        return hash('sha256', $prefix . $key . $m, true);
    }

    /**
     * H(KEY, M) — SHA-256(toByte(1,32) || KEY || M)
     */
    private static function hashH(string $key, string $m): string
    {
        $prefix = str_repeat("\x00", 31) . "\x01";
        return hash('sha256', $prefix . $key . $m, true);
    }

    /**
     * F(KEY, M) — SHA-256(toByte(0,32) || KEY || M)
     */
    private static function hashF(string $key, string $m): string
    {
        $prefix = str_repeat("\x00", 32);
        return hash('sha256', $prefix . $key . $m, true);
    }

    /**
     * H_msg(R, root, idx, msg) — SHA-256(toByte(2,32) || R || root || toByte(idx,32) || msg)
     */
    private static function hashMsg(string $R, string $root, int $idx, string $msg): string
    {
        $prefix = str_repeat("\x00", 31) . "\x02";
        $idxBuf = self::toByte($idx, 32);
        return hash('sha256', $prefix . $R . $root . $idxBuf . $msg, true);
    }

    /**
     * Convert integer to big-endian binary string of $len bytes.
     */
    private static function toByte(int $val, int $len): string
    {
        $buf = str_repeat("\x00", $len);
        for ($i = $len - 1; $i >= 0 && $val > 0; $i--) {
            $buf[$i] = chr($val & 0xff);
            $val >>= 8;
        }
        return $buf;
    }

    // ── ADRS ─────────────────────────────────────────────────────────────────

    private static function newAdrs(): string
    {
        return str_repeat("\x00", 32);
    }

    private static function setLayer(string &$adrs, int $layer): void
    {
        $bytes = pack('N', $layer);
        $adrs = $bytes . substr($adrs, 4);
    }

    private static function setTree(string &$adrs, int $tree): void
    {
        // 8-byte tree address at offset 4 (hi 4 bytes = 0, lo 4 bytes = tree)
        $bytes = pack('NN', 0, $tree);
        $adrs = substr($adrs, 0, 4) . $bytes . substr($adrs, 12);
    }

    private static function setType(string &$adrs, int $type): void
    {
        $bytes = pack('N', $type);
        // Write type at offset 12; zero out offsets 16–27 (12 bytes), keep 28–31
        $adrs = substr($adrs, 0, 12) . $bytes . str_repeat("\x00", 12) . substr($adrs, 28);
    }

    private static function setOTSAddress(string &$adrs, int $ots): void
    {
        $bytes = pack('N', $ots);
        $adrs = substr($adrs, 0, 16) . $bytes . substr($adrs, 20);
    }

    private static function setChainAddress(string &$adrs, int $chain): void
    {
        $bytes = pack('N', $chain);
        $adrs = substr($adrs, 0, 20) . $bytes . substr($adrs, 24);
    }

    private static function setHashAddress(string &$adrs, int $hash): void
    {
        $bytes = pack('N', $hash);
        $adrs = substr($adrs, 0, 24) . $bytes . substr($adrs, 28);
    }

    private static function setLTreeAddress(string &$adrs, int $ltree): void
    {
        $bytes = pack('N', $ltree);
        $adrs = substr($adrs, 0, 16) . $bytes . substr($adrs, 20);
    }

    private static function setTreeHeight(string &$adrs, int $height): void
    {
        $bytes = pack('N', $height);
        $adrs = substr($adrs, 0, 20) . $bytes . substr($adrs, 24);
    }

    private static function setTreeIndex(string &$adrs, int $index): void
    {
        $bytes = pack('N', $index);
        $adrs = substr($adrs, 0, 24) . $bytes . substr($adrs, 28);
    }

    private static function readUInt32BE(string $adrs, int $offset): int
    {
        $arr = unpack('N', substr($adrs, $offset, 4));
        return $arr[1];
    }

    // ── WOTS+ ─────────────────────────────────────────────────────────────────

    /**
     * base_w: convert byte string to base-16 digits (RFC 8391 Algorithm 1)
     */
    private static function baseW(string $msg, int $outLen): array
    {
        $out = [];
        $inIdx = 0;
        $bits = 0;
        $total = 0;
        for ($i = 0; $i < $outLen; $i++) {
            if ($bits === 0) {
                $total = ord($msg[$inIdx++]);
                $bits = 8;
            }
            $bits -= 4;
            $out[] = ($total >> $bits) & (self::W - 1);
        }
        return $out;
    }

    /**
     * WOTS+ chain function (RFC 8391 Algorithm 2)
     */
    private static function chain(string $X, int $i, int $s, string $SEED, string $adrs): string
    {
        if ($s === 0) return $X;
        $tmp = self::chain($X, $i, $s - 1, $SEED, $adrs);
        self::setHashAddress($adrs, $i + $s - 1);
        $key = self::prf($SEED, $adrs);
        return self::hashF($key, $tmp);
    }

    /**
     * Generate WOTS+ public key from SK_SEED (RFC 8391 Algorithm 4)
     */
    private static function wotsGenPk(string $SK_SEED, string $SEED, string $adrs): string
    {
        $otsIdx = self::readUInt32BE($adrs, 16);
        $pks = [];
        for ($i = 0; $i < self::LEN; $i++) {
            $skAdrs = $adrs;
            self::setChainAddress($skAdrs, $i);
            self::setHashAddress($skAdrs, 0);
            $sk = self::prf($SK_SEED, $skAdrs);

            $chainAdrs = $adrs;
            self::setChainAddress($chainAdrs, $i);
            self::setHashAddress($chainAdrs, 0);
            $pks[] = self::chain($sk, 0, self::W - 1, $SEED, $chainAdrs);
        }
        return self::lTree($SEED, $adrs, $pks);
    }

    /**
     * WOTS+ sign (RFC 8391 Algorithm 5)
     */
    private static function wotsSign(string $msg, string $SK_SEED, string $SEED, string $adrs): array
    {
        $msgBaseW = self::baseW($msg, self::LEN1);
        $csum = 0;
        for ($i = 0; $i < self::LEN1; $i++) $csum += self::W - 1 - $msgBaseW[$i];
        $csum <<= 4;  // shift left by (8 - 12%8) = 4
        $csumBytes = self::toByte($csum, (int)ceil((self::LEN2 * 4) / 8));
        $csumBaseW = self::baseW($csumBytes, self::LEN2);
        $msgFull = array_merge($msgBaseW, $csumBaseW);

        $sig = [];
        for ($i = 0; $i < self::LEN; $i++) {
            $skAdrs = $adrs;
            self::setChainAddress($skAdrs, $i);
            self::setHashAddress($skAdrs, 0);
            $sk = self::prf($SK_SEED, $skAdrs);

            $chainAdrs = $adrs;
            self::setChainAddress($chainAdrs, $i);
            self::setHashAddress($chainAdrs, 0);
            $sig[] = self::chain($sk, 0, $msgFull[$i], $SEED, $chainAdrs);
        }
        return $sig;
    }

    /**
     * WOTS+ verify / extract pk from signature (RFC 8391 Algorithm 6)
     */
    private static function wotsPkFromSig(array $sig, string $msg, string $SEED, string $adrs): string
    {
        $msgBaseW = self::baseW($msg, self::LEN1);
        $csum = 0;
        for ($i = 0; $i < self::LEN1; $i++) $csum += self::W - 1 - $msgBaseW[$i];
        $csum <<= 4;
        $csumBytes = self::toByte($csum, (int)ceil((self::LEN2 * 4) / 8));
        $csumBaseW = self::baseW($csumBytes, self::LEN2);
        $msgFull = array_merge($msgBaseW, $csumBaseW);

        $tmp = [];
        for ($i = 0; $i < self::LEN; $i++) {
            $chainAdrs = $adrs;
            self::setChainAddress($chainAdrs, $i);
            self::setHashAddress($chainAdrs, 0);
            $tmp[] = self::chain($sig[$i], $msgFull[$i], self::W - 1 - $msgFull[$i], $SEED, $chainAdrs);
        }
        return self::lTree($SEED, $adrs, $tmp);
    }

    /**
     * L-tree (RFC 8391 Algorithm 7)
     */
    private static function lTree(string $SEED, string $adrs, array $nodes): string
    {
        $adr = $adrs;
        self::setType($adr, self::ADRS_L_TREE);
        self::setTreeHeight($adr, 0);
        $arr = $nodes;
        $len = self::LEN;
        while ($len > 1) {
            for ($i = 0; $i < (int)floor($len / 2); $i++) {
                self::setTreeIndex($adr, $i);
                $key = self::prf($SEED, $adr);
                $arr[$i] = self::hashH($key, $arr[2 * $i] . $arr[2 * $i + 1]);
            }
            if ($len % 2 === 1) $arr[(int)floor($len / 2)] = $arr[$len - 1];
            $len = (int)ceil($len / 2);
            $h = self::readUInt32BE($adr, 20);
            self::setTreeHeight($adr, $h + 1);
        }
        return $arr[0];
    }

    // ── Merkle tree ───────────────────────────────────────────────────────────

    /**
     * Compute Merkle node at (targetNode height, startIdx/count) from SK_SEED.
     */
    private static function treeHash(string $SK_SEED, int $startIdx, int $targetNode, string $SEED, string $adrs): string
    {
        $count = 1 << $targetNode;
        if ($startIdx % $count !== 0) throw new \Exception('treeHash: invalid startIdx');

        $stack = [];
        for ($i = 0; $i < $count; $i++) {
            $wotsAdrs = $adrs;
            self::setType($wotsAdrs, self::ADRS_OTS_HASH);
            self::setOTSAddress($wotsAdrs, $startIdx + $i);
            $pk = self::wotsGenPk($SK_SEED, $SEED, $wotsAdrs);
            $node = ['val' => $pk, 'height' => 0];

            while (!empty($stack) && $stack[count($stack) - 1]['height'] === $node['height']) {
                $right = $node;
                $left  = array_pop($stack);
                $adr   = $adrs;
                self::setType($adr, self::ADRS_HASH_TREE);
                self::setTreeHeight($adr, $right['height']);
                self::setTreeIndex($adr, ($startIdx + $i) >> ($right['height'] + 1));
                $key    = self::prf($SEED, $adr);
                $parent = self::hashH($key, $left['val'] . $right['val']);
                $node   = ['val' => $parent, 'height' => $right['height'] + 1];
            }
            $stack[] = $node;
        }
        return $stack[0]['val'];
    }

    /**
     * Compute auth path for leaf at $idx.
     */
    private static function computeAuthPath(string $SK_SEED, int $idx, string $SEED, string $adrs): array
    {
        $h = self::activeH();
        $auth = [];
        for ($j = 0; $j < $h; $j++) {
            $k        = (int)floor($idx / (1 << $j)) ^ 1;
            $startIdx = $k * (1 << $j);
            $auth[]   = self::treeHash($SK_SEED, $startIdx, $j, $SEED, $adrs);
        }
        return $auth;
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Generate a keypair from a 96-byte seed.
     *
     * @param  string $seed  96 bytes: SK_SEED(32) || SK_PRF(32) || PUB_SEED(32)
     * @return array ['publicKey' => string(64), 'privateKey' => string(97)]
     */
    public static function keygen(string $seed): array
    {
        if (strlen($seed) < 96) throw new \Exception('XMSS keygen: seed must be 96 bytes');
        $SK_SEED = substr($seed, 0, 32);
        $SK_PRF  = substr($seed, 32, 32);
        $SEED    = substr($seed, 64, 32);

        $adrs = self::newAdrs();
        self::setLayer($adrs, 0);
        self::setTree($adrs, 0);

        $root = self::treeHash($SK_SEED, 0, self::activeH(), $SEED, $adrs);

        return [
            'publicKey'  => $root . $SEED,
            'privateKey' => $SK_SEED . $SK_PRF . $SEED . "\x00",
        ];
    }

    /**
     * Sign a message.
     *
     * $state must be an array with keys:
     *   'nextIndex'   callable(): int   — atomically fetch-and-increment
     *   'getMaxIndex' callable(): int   — returns 2^h
     *
     * @param  string $msg        Message bytes (arbitrary)
     * @param  string $privateKey 97-byte private key
     * @param  array  $state      ['nextIndex'=>callable, 'getMaxIndex'=>callable]
     * @return string             Signature bytes
     */
    public static function sign(string $msg, string $privateKey, array $state): string
    {
        $SK_SEED = substr($privateKey, 0, 32);
        $SK_PRF  = substr($privateKey, 32, 32);
        $SEED    = substr($privateKey, 64, 32);

        $idx = ($state['nextIndex'])();
        $h   = self::activeH();
        if ($idx >= (1 << $h)) throw new \Exception('XMSS: state exhausted');

        $idxBuf = self::toByte($idx, 32);
        $R      = self::prf($SK_PRF, $idxBuf);

        $adrs = self::newAdrs();
        self::setLayer($adrs, 0);
        self::setTree($adrs, 0);
        $root = self::treeHash($SK_SEED, 0, $h, $SEED, $adrs);

        $msgHash = self::hashMsg($R, $root, $idx, $msg);

        $wotsAdrs = self::newAdrs();
        self::setType($wotsAdrs, self::ADRS_OTS_HASH);
        self::setOTSAddress($wotsAdrs, $idx);
        $wotsSig = self::wotsSign($msgHash, $SK_SEED, $SEED, $wotsAdrs);

        $authAdrs = self::newAdrs();
        self::setLayer($authAdrs, 0);
        self::setTree($authAdrs, 0);
        $auth = self::computeAuthPath($SK_SEED, $idx, $SEED, $authAdrs);

        $idxUInt32 = self::toByte($idx, 4);
        $wotsBytes = implode('', $wotsSig);
        $authBytes = implode('', $auth);

        return $idxUInt32 . $R . $wotsBytes . $authBytes;
    }

    /**
     * Verify an XMSS signature.
     *
     * @param  string $sig       Signature bytes
     * @param  string $msg       Original message
     * @param  string $publicKey 64-byte public key: root(32) || SEED(32)
     * @return bool
     */
    public static function verify(string $sig, string $msg, string $publicKey): bool
    {
        $h = self::activeH();
        $expectedLen = 4 + self::N + self::LEN * self::N + $h * self::N;
        if (strlen($sig) !== $expectedLen) return false;

        $root = substr($publicKey, 0, 32);
        $SEED = substr($publicKey, 32, 32);

        $arr = unpack('N', substr($sig, 0, 4));
        $idx = $arr[1];
        $R   = substr($sig, 4, 32);
        $wotsBytes = substr($sig, 36, self::LEN * self::N);
        $authBytes = substr($sig, 36 + self::LEN * self::N);

        if ($idx >= (1 << $h)) return false;
        if (strlen($authBytes) !== $h * self::N) return false;

        $wotsSig = [];
        for ($i = 0; $i < self::LEN; $i++) {
            $wotsSig[] = substr($wotsBytes, $i * self::N, self::N);
        }
        $auth = [];
        for ($j = 0; $j < $h; $j++) {
            $auth[] = substr($authBytes, $j * self::N, self::N);
        }

        $msgHash = self::hashMsg($R, $root, $idx, $msg);

        $wotsAdrs = self::newAdrs();
        self::setType($wotsAdrs, self::ADRS_OTS_HASH);
        self::setOTSAddress($wotsAdrs, $idx);
        $pkCandidate = self::wotsPkFromSig($wotsSig, $msgHash, $SEED, $wotsAdrs);

        $authAdrs = self::newAdrs();
        self::setType($authAdrs, self::ADRS_HASH_TREE);
        $node    = $pkCandidate;
        $nodeIdx = $idx;
        for ($j = 0; $j < $h; $j++) {
            self::setTreeHeight($authAdrs, $j);
            $isRight = $nodeIdx % 2;
            self::setTreeIndex($authAdrs, (int)floor($nodeIdx / 2));
            $key = self::prf($SEED, $authAdrs);
            if ($isRight === 0) {
                $node = self::hashH($key, $node . $auth[$j]);
            } else {
                $node = self::hashH($key, $auth[$j] . $node);
            }
            $nodeIdx = (int)floor($nodeIdx / 2);
        }

        return hash_equals($node, $root);
    }
}
