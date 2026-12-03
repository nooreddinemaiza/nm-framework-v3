<?php

declare(strict_types=1);

namespace Core\Services\Registry;

use InvalidArgumentException;
use OpenSSLAsymmetricKey;

final class OpenSslPackageSignatureVerifier implements PackageSignatureVerifierInterface
{
    /**
     * @param array<string, string> $trustedKeys key ID => PEM public key
     * @param list<string> $revokedKeyIds
     * @param list<string> $revokedPackageHashes
     */
    public function __construct(
        private readonly array $trustedKeys = [],
        private readonly array $revokedKeyIds = [],
        private readonly array $revokedPackageHashes = [],
    ) {
        foreach ($trustedKeys as $keyId => $publicKey) {
            if (!is_string($keyId)
                || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $keyId) !== 1
                || !is_string($publicKey)
                || trim($publicKey) === '') {
                throw new InvalidArgumentException('La liste des clés publiques de signature est invalide.');
            }
        }
        foreach ($revokedKeyIds as $keyId) {
            if (!is_string($keyId) || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $keyId) !== 1) {
                throw new InvalidArgumentException('La liste des clés de signature révoquées est invalide.');
            }
        }
        foreach ($revokedPackageHashes as $hash) {
            if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/i', $hash) !== 1) {
                throw new InvalidArgumentException('La liste des empreintes de paquet révoquées est invalide.');
            }
        }
    }

    public function verify(
        string $serviceId,
        string $version,
        string $sha256,
        string $keyId,
        string $signature
    ): void {
        if (in_array($keyId, $this->revokedKeyIds, true)) {
            throw new RegistryException("La clé de signature [{$keyId}] a été révoquée.");
        }
        foreach ($this->revokedPackageHashes as $revokedHash) {
            if (hash_equals(strtolower($revokedHash), strtolower($sha256))) {
                throw new RegistryException('L’empreinte de ce paquet a été révoquée.');
            }
        }

        $publicKeyPem = $this->trustedKeys[$keyId] ?? null;
        if ($publicKeyPem === null) {
            throw new RegistryException("La clé de signature [{$keyId}] n’est pas approuvée localement.");
        }
        $decodedSignature = base64_decode($signature, true);
        if ($decodedSignature === false || base64_encode($decodedSignature) !== $signature) {
            throw new RegistryException('La signature du paquet n’est pas un Base64 valide.');
        }

        $publicKey = openssl_pkey_get_public($publicKeyPem);
        if (!$publicKey instanceof OpenSSLAsymmetricKey) {
            throw new InvalidArgumentException("La clé publique de signature [{$keyId}] n’est pas un PEM valide.");
        }
        $result = openssl_verify(
            self::signedPayload($serviceId, $version, strtolower($sha256)),
            $decodedSignature,
            $publicKey,
            OPENSSL_ALGO_SHA256
        );
        if ($result !== 1) {
            throw new RegistryException(
                $result === 0
                    ? 'La signature du paquet ne correspond pas à son identifiant, sa version et son empreinte.'
                    : 'OpenSSL n’a pas pu vérifier la signature du paquet.'
            );
        }
    }

    public static function signedPayload(string $serviceId, string $version, string $sha256): string
    {
        return "nm-service-package-v1\n{$serviceId}\n{$version}\n" . strtolower($sha256);
    }
}
