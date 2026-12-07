Q.exports(function (Q) {

	/**
	 * Sign an OpenClaim with a P-256 keypair derived from a secret.
	 *
	 * Derives a deterministic keypair from the secret via Q.Crypto.internalKeypair
	 * (ES256 format: HKDF-SHA256 scalar, same derivation as Q.Crypto.sign).
	 *
	 * Signing model:
	 *   canon = RFC8785(claim without sig)
	 *   digest = SHA-256(canon)              — noble p256 hashes internally
	 *   sig = p256.sign(digest, privateKey)  — raw 64-byte r||s, low-S normalized
	 *   sig[i] = base64(sig)                 — stored in sig[] at matching key index
	 *
	 * The public key URI (data:key/es256;base64,<SPKI-DER>) is derived from
	 * the raw uncompressed public key and appended to key[] if not already present.
	 *
	 * NOTE: signatures are raw r||s (64 bytes), NOT DER — this matches the OCP
	 * reference implementation and SubtleCrypto's native signature format.
	 * Q.Crypto.sign by contrast produces DER for typed-message signing.
	 *
	 * Pass existing = { keys, signatures } to add a signature alongside existing
	 * ones in a multisig claim without disturbing them.
	 *
	 * @static
	 * @method sign
	 *
	 * @param  {Object}     claim             OCP claim object
	 * @param  {Uint8Array} secret            Raw binary secret (32 bytes recommended)
	 * @param  {Object}     [existing={}]     { keys, signatures } for multisig
	 *
	 * @return {Q.Promise<Object>}  Claim with key[] and sig[] populated
	 */
	return function Q_Crypto_OpenClaim_sign(claim, secret, existing) {

		existing = existing || {};
		var format = (existing.format || "ES256").toUpperCase();

		_validateNumbers(claim);

		if (format === "ML-DSA-65") {
			return _signPQ(claim, secret, existing);
		}

		if (format === "EDDSA") {
			return _signEdDSA(claim, secret, existing);
		}

		if (format === "SPHINCS128S") {
			return _signSPHINCS(claim, secret, existing);
		}

		if (format === "XMSS20") {
			return _signXMSS(claim, secret, existing);
		}

		// ── ES256 path (default) ─────────────────────────────────────────────
		return Q.Promise.resolve(
			import(Q.url("{{Q}}/js/crypto/curves/nist.js"))
		).then(function (noble) {

			return Q.Crypto.internalKeypair({
				secret: secret,
				format: "ES256"
			}).then(function (kp) {

				return _rawPublicKeyToKeyString(kp.publicKey).then(function (signerKey) {

					var keys = _toArray(existing.keys != null ? existing.keys : claim.key);
					var sigs = _normalizeSigs(existing.signatures != null ? existing.signatures : claim.sig);

					_ensureStringKeys(keys);
					_ensureUniqueKeys(keys);
					if (keys.indexOf(signerKey) < 0) { keys.push(signerKey); }

					var state = _buildSortedState(keys, sigs);

					var tmp = Object.assign({}, claim, { key: state.keys, sig: state.signatures });

					return Q.Crypto.OpenClaim.canonicalize(tmp).then(function (canon) {

						var data = new TextEncoder().encode(canon);

						return crypto.subtle.digest("SHA-256", data).then(function (digestBuffer) {

							var digest = new Uint8Array(digestBuffer);

							var sigBytes = noble.p256.sign(digest, kp.privateKey, {
								prehash: false
							});

							var idx = state.keys.indexOf(signerKey);
							state.signatures[idx] = Q.Data.toBase64(sigBytes);

							return Object.assign({}, claim, {
								key: state.keys,
								sig: state.signatures
							});
						});
					});
				});
			});
		});
	};

	// ── ML-DSA-65 signing (post-quantum) ─────────────────────────────────────

	function _signPQ(claim, secret, existing) {
		return Q.Promise.resolve(
			import(Q.url("{{Q}}/js/crypto/pq/ml-dsa.js"))
		).then(function (pq) {

			return Q.Crypto.internalKeypair({
				secret: secret,
				format: "ML-DSA-65"
			}).then(function (kp) {

				var signerKey = _pqPublicKeyToKeyString(kp.publicKey);

				var keys = _toArray(existing.keys != null ? existing.keys : claim.key);
				var sigs = _normalizeSigs(existing.signatures != null ? existing.signatures : claim.sig);

				_ensureStringKeys(keys);
				_ensureUniqueKeys(keys);
				if (keys.indexOf(signerKey) < 0) { keys.push(signerKey); }

				var state = _buildSortedState(keys, sigs);

				var tmp = Object.assign({}, claim, { key: state.keys, sig: state.signatures });

				return Q.Crypto.OpenClaim.canonicalize(tmp).then(function (canon) {

					// ML-DSA-65 signs canonical bytes directly (FIPS 204 hashes internally)
					var canonBytes = new TextEncoder().encode(canon);
					var sigRaw = pq.ml_dsa65.sign(canonBytes, kp.privateKey);

					var idx = state.keys.indexOf(signerKey);
					state.signatures[idx] = Q.Data.toBase64(sigRaw);

					return Object.assign({}, claim, {
						key: state.keys,
						sig: state.signatures
					});
				});
			});
		});
	}

	function _pqPublicKeyToKeyString(publicKey) {
		return "data:key/ml-dsa-65;base64," + Q.Data.toBase64(publicKey);
	}

	// ── EdDSA (Ed25519) signing ───────────────────────────────────────────────

	function _signEdDSA(claim, secret, existing) {
		return Q.Crypto.internalKeypair({
			secret: secret,
			format: "EDDSA"
		}).then(function (kp) {
			var signerKey = "data:key/eddsa;base64," + Q.Data.toBase64(kp.publicKey);

			var keys = _toArray(existing.keys != null ? existing.keys : claim.key);
			var sigs = _normalizeSigs(existing.signatures != null ? existing.signatures : claim.sig);

			_ensureStringKeys(keys);
			_ensureUniqueKeys(keys);
			if (keys.indexOf(signerKey) < 0) { keys.push(signerKey); }

			var state = _buildSortedState(keys, sigs);
			var tmp   = Object.assign({}, claim, { key: state.keys, sig: state.signatures });

			return Q.Crypto.OpenClaim.canonicalize(tmp).then(function (canon) {
				var canonBytes = new TextEncoder().encode(canon);

				// Import 32-byte seed as PKCS8 DER Ed25519 private key
				var pkcs8Hdr = new Uint8Array([
					0x30,0x2e,0x02,0x01,0x00,0x30,0x05,0x06,0x03,0x2b,0x65,0x70,
					0x04,0x22,0x04,0x20
				]);
				var pkcs8Der = new Uint8Array(pkcs8Hdr.length + kp.privateKey.length);
				pkcs8Der.set(pkcs8Hdr);
				pkcs8Der.set(kp.privateKey, pkcs8Hdr.length);

				return crypto.subtle.importKey(
					"pkcs8",
					pkcs8Der,
					{ name: "Ed25519" },
					false,
					["sign"]
				).then(function (privCryptoKey) {
					return crypto.subtle.sign(
						{ name: "Ed25519" },
						privCryptoKey,
						canonBytes
					);
				}).then(function (sigBuf) {
					var idx = state.keys.indexOf(signerKey);
					state.signatures[idx] = Q.Data.toBase64(new Uint8Array(sigBuf));
					return Object.assign({}, claim, {
						key: state.keys,
						sig: state.signatures
					});
				});
			});
		});
	}

	// ── SPHINCS+-SHA2-128s signing ────────────────────────────────────────────

	function _signSPHINCS(claim, secret, existing) {
		return Q.Promise.resolve(
			import(Q.url("{{Q}}/js/crypto/pq/slh-dsa.js"))
		).then(function (pq) {
			return Q.Crypto.internalKeypair({
				secret: secret,
				format: "SPHINCS128S"
			}).then(function (kp) {
				var signerKey = "data:key/sphincs128s;base64," + Q.Data.toBase64(kp.publicKey);

				var keys = _toArray(existing.keys != null ? existing.keys : claim.key);
				var sigs = _normalizeSigs(existing.signatures != null ? existing.signatures : claim.sig);

				_ensureStringKeys(keys);
				_ensureUniqueKeys(keys);
				if (keys.indexOf(signerKey) < 0) { keys.push(signerKey); }

				var state = _buildSortedState(keys, sigs);
				var tmp   = Object.assign({}, claim, { key: state.keys, sig: state.signatures });

				return Q.Crypto.OpenClaim.canonicalize(tmp).then(function (canon) {
					var canonBytes = new TextEncoder().encode(canon);
					var sigRaw = pq.slh_dsa_sha2_128s.sign(canonBytes, kp.privateKey);
					var idx = state.keys.indexOf(signerKey);
					state.signatures[idx] = Q.Data.toBase64(sigRaw);
					return Object.assign({}, claim, {
						key: state.keys,
						sig: state.signatures
					});
				});
			});
		});
	}

	// ── XMSS-SHA2-20-256 signing ─────────────────────────────────────────────

	function _signXMSS(claim, secret, existing) {
		return Q.Promise.resolve(
			import(Q.url("{{Q}}/js/crypto/xmss20.js"))
		).then(function (xmss) {
			return Q.Crypto.internalKeypair({
				secret: secret,
				format: "XMSS20"
			}).then(function (kp) {
				var signerKey = "data:key/xmss20;base64," + Q.Data.toBase64(kp.publicKey);

				var keys = _toArray(existing.keys != null ? existing.keys : claim.key);
				var sigs = _normalizeSigs(existing.signatures != null ? existing.signatures : claim.sig);

				_ensureStringKeys(keys);
				_ensureUniqueKeys(keys);
				if (keys.indexOf(signerKey) < 0) { keys.push(signerKey); }

				var state = _buildSortedState(keys, sigs);
				var tmp   = Object.assign({}, claim, { key: state.keys, sig: state.signatures });

				return Q.Crypto.OpenClaim.canonicalize(tmp).then(function (canon) {
					var canonBytes = new TextEncoder().encode(canon);

					var xmssState = existing.xmssState;
					if (!xmssState) {
						throw new Error("Q.Crypto.OpenClaim.sign: XMSS20 requires existing.xmssState");
					}

					return xmss.sign(canonBytes, kp.privateKey, xmssState).then(function (sigBuf) {
						var idx = state.keys.indexOf(signerKey);
						state.signatures[idx] = Q.Data.toBase64(sigBuf instanceof Uint8Array ? sigBuf : new Uint8Array(sigBuf));
						return Object.assign({}, claim, {
							key: state.keys,
							sig: state.signatures
						});
					});
				});
			});
		});
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	function _toArray(v) {
		return v == null ? [] : Array.isArray(v) ? v : [v];
	}

	function _normalizeSigs(v) {
		return _toArray(v).map(function (x) { return x == null ? null : String(x); });
	}

	function _ensureStringKeys(keys) {
		keys.forEach(function (k) {
			if (typeof k !== "string") {
				throw new Error("Q.Crypto.OpenClaim.sign: all keys must be strings");
			}
		});
	}

	function _ensureUniqueKeys(keys) {
		var seen = {};
		keys.forEach(function (k) {
			if (seen[k]) { throw new Error("Q.Crypto.OpenClaim.sign: duplicate key: " + k); }
			seen[k] = true;
		});
	}

	function _buildSortedState(keys, sigs) {
		if (sigs.length > keys.length) {
			throw new Error("Q.Crypto.OpenClaim.sign: more signatures than keys");
		}
		var pairs = keys.map(function (k, i) {
			return { key: k, sig: i < sigs.length ? sigs[i] : null };
		});
		pairs.sort(function (a, b) { return a.key < b.key ? -1 : a.key > b.key ? 1 : 0; });
		return {
			keys:       pairs.map(function (p) { return p.key; }),
			signatures: pairs.map(function (p) { return p.sig; })
		};
	}

	function _validateNumbers(v, path) {
		path = path || "claim";
		if (Array.isArray(v)) {
			v.forEach(function (item, i) { _validateNumbers(item, path + "[" + i + "]"); });
			return;
		}
		if (v && typeof v === "object") {
			Object.keys(v).forEach(function (k) { _validateNumbers(v[k], path + "." + k); });
			return;
		}
		if (typeof v === "number" && Number.isInteger(v) && !Number.isSafeInteger(v)) {
			throw new Error(
				"Q.Crypto.OpenClaim.sign: integer at " + path +
				" exceeds safe range — use a string"
			);
		}
	}

	// Export the raw uncompressed P-256 point as a data:key/es256;base64,<SPKI> URI.
	// Uses SubtleCrypto importKey("raw") → exportKey("spki") — the canonical path.
	function _rawPublicKeyToKeyString(rawPublicKey) {
		return crypto.subtle.importKey(
			"raw",
			rawPublicKey,
			{ name: "ECDSA", namedCurve: "P-256" },
			true,       // extractable = true so we can export as SPKI
			["verify"]
		).then(function (cryptoKey) {
			return crypto.subtle.exportKey("spki", cryptoKey);
		}).then(function (spkiBuffer) {
			return "data:key/es256;base64," + Q.Data.toBase64(new Uint8Array(spkiBuffer));
		});
	}

});
