<?php

declare(strict_types=1);

namespace AmuleStats;

use RuntimeException;

/**
 * Binary parser for eMule / aMule known.met files.
 *
 * Supports MET_HEADER (0x0E), MET_HEADER_I64TAGS (0x0F),
 * MET_HEADER_WITH_LARGEFILES (0xE0), and MET_HEADER_WITH_LARGEFILES_I64TAGS (0xE1),
 * including standard and compressed (0x80) tags, 64-bit sizes/transfers,
 * and split HI/LO tags (FT_FILESIZE_HI, FT_ATTRANSFERREDHI).
 */
final class KnownMetParser
{
    public const NO_EXTENSION = '__none__';

    public const MET_HEADER = 0x0E;
    public const MET_HEADER_I64TAGS = 0x0F;
    public const MET_HEADER_WITH_LARGEFILES = 0xE0;
    public const MET_HEADER_WITH_LARGEFILES_I64TAGS = 0xE1;

    // Tag value types
    public const TAGTYPE_HASH16 = 0x01;
    public const TAGTYPE_STRING = 0x02;
    public const TAGTYPE_UINT32 = 0x03;
    public const TAGTYPE_FLOAT32 = 0x04;
    public const TAGTYPE_BOOL = 0x05;
    public const TAGTYPE_BOOLARRAY = 0x06;
    public const TAGTYPE_BLOB = 0x07;
    public const TAGTYPE_UINT16 = 0x08;
    public const TAGTYPE_UINT8 = 0x09;
    public const TAGTYPE_BSOB = 0x0A;
    public const TAGTYPE_UINT64 = 0x0B;
    public const TAGTYPE_STR1 = 0x11;
    public const TAGTYPE_STR22 = 0x26;

    // File tag IDs (FT_*)
    public const FT_FILENAME = 0x01;
    public const FT_FILESIZE = 0x02;
    public const FT_FILETYPE = 0x03;
    public const FT_FILEFORMAT = 0x04;
    public const FT_LASTSEENCOMPLETE = 0x05;
    public const FT_PERMISSIONS = 0x14;
    public const FT_ULPRIORITY = 0x19;
    public const FT_KADLASTPUBLISHKEY = 0x20;
    public const FT_KADLASTPUBLISHSRC = 0x21;
    public const FT_KADLASTPUBLISHNOTES = 0x26;
    public const FT_AICH_HASH = 0x27;
    public const FT_FILESIZE_HI = 0x3A;
    public const FT_ATTRANSFERRED = 0x50;
    public const FT_ATREQUESTED = 0x51;
    public const FT_ATACCEPTED = 0x52;
    public const FT_CATEGORY = 0x53;
    public const FT_ATTRANSFERREDHI = 0x54;
    public const FT_MEDIA_ARTIST = 0xD0;
    public const FT_MEDIA_ALBUM = 0xD1;
    public const FT_MEDIA_TITLE = 0xD2;
    public const FT_MEDIA_LENGTH = 0xD3;
    public const FT_MEDIA_BITRATE = 0xD4;
    public const FT_MEDIA_CODEC = 0xD5;
    public const FT_FILECOMMENT = 0xF6;
    public const FT_FILERATING = 0xF7;

    public const PRIORITY_LABELS = [
        4 => 'Very Low',
        0 => 'Low',
        1 => 'Normal',
        2 => 'High',
        3 => 'Release',
        5 => 'Auto',
        6 => 'PowerShare',
    ];

    public const TAG_ID_NAMES = [
        self::FT_FILENAME => 'FT_FILENAME',
        self::FT_FILESIZE => 'FT_FILESIZE',
        self::FT_FILETYPE => 'FT_FILETYPE',
        self::FT_FILEFORMAT => 'FT_FILEFORMAT',
        self::FT_LASTSEENCOMPLETE => 'FT_LASTSEENCOMPLETE',
        self::FT_PERMISSIONS => 'FT_PERMISSIONS',
        self::FT_ULPRIORITY => 'FT_ULPRIORITY',
        self::FT_KADLASTPUBLISHKEY => 'FT_KADLASTPUBLISHKEY',
        self::FT_KADLASTPUBLISHSRC => 'FT_KADLASTPUBLISHSRC',
        self::FT_KADLASTPUBLISHNOTES => 'FT_KADLASTPUBLISHNOTES',
        self::FT_AICH_HASH => 'FT_AICH_HASH',
        self::FT_FILESIZE_HI => 'FT_FILESIZE_HI',
        self::FT_ATTRANSFERRED => 'FT_ATTRANSFERRED',
        self::FT_ATREQUESTED => 'FT_ATREQUESTED',
        self::FT_ATACCEPTED => 'FT_ATACCEPTED',
        self::FT_CATEGORY => 'FT_CATEGORY',
        self::FT_ATTRANSFERREDHI => 'FT_ATTRANSFERREDHI',
        self::FT_MEDIA_ARTIST => 'FT_MEDIA_ARTIST',
        self::FT_MEDIA_ALBUM => 'FT_MEDIA_ALBUM',
        self::FT_MEDIA_TITLE => 'FT_MEDIA_TITLE',
        self::FT_MEDIA_LENGTH => 'FT_MEDIA_LENGTH',
        self::FT_MEDIA_BITRATE => 'FT_MEDIA_BITRATE',
        self::FT_MEDIA_CODEC => 'FT_MEDIA_CODEC',
        self::FT_FILECOMMENT => 'FT_FILECOMMENT',
        self::FT_FILERATING => 'FT_FILERATING',
    ];

    /**
     * Parse a known.met file and return metadata + list of records.
     *
     * @return array{
     *   meta: array{
     *     path: string,
     *     file_size: int,
     *     modified_at: int,
     *     version: int,
     *     version_hex: string,
     *     declared_records: int,
     *     parsed_records: int,
     *     bytes_read: int,
     *     trailing_bytes: int,
     *     parse_time_ms: float
     *   },
     *   files: list<array<string, mixed>>
     * }
     */
    public function parse(string $path): array
    {
        $start = microtime(true);

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException(I18n::t('err.file_unreadable', ['path' => $path]));
        }

        $data = file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException(I18n::t('err.file_read_error', ['path' => $path]));
        }

        $len = strlen($data);
        if ($len < 5) {
            throw new RuntimeException(I18n::t('err.file_too_small'));
        }

        $offset = 0;
        $version = ord($data[$offset]);
        $offset += 1;

        $validVersions = [
            self::MET_HEADER,
            self::MET_HEADER_I64TAGS,
            self::MET_HEADER_WITH_LARGEFILES,
            self::MET_HEADER_WITH_LARGEFILES_I64TAGS,
        ];
        if (!in_array($version, $validVersions, true)) {
            throw new RuntimeException(I18n::t('err.invalid_header', ['hex' => sprintf('0x%02X', $version)]));
        }

        $recordCount = $this->readUint32($data, $offset, $len);
        $files = [];

        for ($i = 0; $i < $recordCount; $i++) {
            if ($offset >= $len) {
                break;
            }
            $files[] = $this->readRecord($data, $offset, $len, $i);
        }

        $elapsedMs = round((microtime(true) - $start) * 1000, 2);

        return [
            'meta' => [
                'path' => realpath($path) ?: $path,
                'file_size' => $len,
                'modified_at' => (int) (filemtime($path) ?: 0),
                'version' => $version,
                'version_hex' => sprintf('0x%02X', $version),
                'declared_records' => $recordCount,
                'parsed_records' => count($files),
                'bytes_read' => $offset,
                'trailing_bytes' => $len - $offset,
                'parse_time_ms' => $elapsedMs,
            ],
            'files' => $files,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readRecord(string $data, int &$offset, int $len, int $index): array
    {
        $date = $this->readUint32($data, $offset, $len);
        $hashRaw = $this->readBytes($data, $offset, $len, 16);
        $hash = strtoupper(bin2hex($hashRaw));
        $partCount = $this->readUint16($data, $offset, $len);

        // Skip part hashes (16 bytes each)
        $partBytes = $partCount * 16;
        if ($offset + $partBytes > $len) {
            throw new RuntimeException("Unexpected EOF while reading part hashes in record #{$index}");
        }
        $offset += $partBytes;

        $tagCount = $this->readUint32($data, $offset, $len);

        $filename = '';
        $altFilenames = [];
        $sizeLo = 0;
        $sizeHi = 0;
        $sizeIs64 = false;
        $transferredLo = 0;
        $transferredHi = 0;
        $transferredIs64 = false;
        $requested = 0;
        $accepted = 0;
        $priority = 5; // Default Auto
        $permissions = 0;
        $fileType = '';
        $fileFormat = '';
        $aichHash = '';
        $kadPublishKey = 0;
        $kadPublishSrc = 0;
        $kadPublishNotes = 0;
        $lastSeenComplete = 0;
        $lastShared = 0;
        $comment = '';
        $rating = 0;
        $category = 0;
        $media = [];
        $extraTags = [];

        for ($t = 0; $t < $tagCount; $t++) {
            $tag = $this->readTag($data, $offset, $len, $index, $t);
            $id = $tag['id'];
            $name = $tag['name'];
            $value = $tag['value'];
            $type = $tag['type'];

            if ($id !== null) {
                switch ($id) {
                    case self::FT_FILENAME:
                        $str = $this->normalizeUtf8((string) $value);
                        if ($filename === '') {
                            $filename = $str;
                        } elseif ($str !== $filename && !in_array($str, $altFilenames, true)) {
                            $altFilenames[] = $str;
                        }
                        break;

                    case self::FT_FILESIZE:
                        if ($type === self::TAGTYPE_UINT64) {
                            $sizeLo = (int) $value;
                            $sizeIs64 = true;
                        } else {
                            $sizeLo = (int) $value;
                        }
                        break;

                    case self::FT_FILESIZE_HI:
                        $sizeHi = (int) $value;
                        break;

                    case self::FT_ATTRANSFERRED:
                        if ($type === self::TAGTYPE_UINT64) {
                            $transferredLo = (int) $value;
                            $transferredIs64 = true;
                        } else {
                            $transferredLo = (int) $value;
                        }
                        break;

                    case self::FT_ATTRANSFERREDHI:
                        $transferredHi = (int) $value;
                        break;

                    case self::FT_ATREQUESTED:
                        $requested = (int) $value;
                        break;

                    case self::FT_ATACCEPTED:
                        $accepted = (int) $value;
                        break;

                    case self::FT_ULPRIORITY:
                        $priority = (int) $value;
                        break;

                    case self::FT_PERMISSIONS:
                        $permissions = (int) $value;
                        break;

                    case self::FT_FILETYPE:
                        $fileType = $this->normalizeUtf8((string) $value);
                        break;

                    case self::FT_FILEFORMAT:
                        $fileFormat = strtolower($this->normalizeUtf8((string) $value));
                        break;

                    case self::FT_AICH_HASH:
                        $aichHash = (string) $value;
                        break;

                    case self::FT_KADLASTPUBLISHKEY:
                        $kadPublishKey = (int) $value;
                        break;

                    case self::FT_KADLASTPUBLISHSRC:
                        $kadPublishSrc = (int) $value;
                        break;

                    case self::FT_KADLASTPUBLISHNOTES:
                        $kadPublishNotes = (int) $value;
                        break;

                    case self::FT_LASTSEENCOMPLETE:
                        $lastSeenComplete = (int) $value;
                        break;

                    case self::FT_CATEGORY:
                        $category = (int) $value;
                        break;

                    case self::FT_FILECOMMENT:
                        $comment = $this->normalizeUtf8((string) $value);
                        break;

                    case self::FT_FILERATING:
                        $rating = (int) $value;
                        break;

                    case self::FT_MEDIA_ARTIST:
                        $media['artist'] = $this->normalizeUtf8((string) $value);
                        break;

                    case self::FT_MEDIA_ALBUM:
                        $media['album'] = $this->normalizeUtf8((string) $value);
                        break;

                    case self::FT_MEDIA_TITLE:
                        $media['title'] = $this->normalizeUtf8((string) $value);
                        break;

                    case self::FT_MEDIA_LENGTH:
                        $media['length'] = (int) $value;
                        break;

                    case self::FT_MEDIA_BITRATE:
                        $media['bitrate'] = (int) $value;
                        break;

                    case self::FT_MEDIA_CODEC:
                        $media['codec'] = $this->normalizeUtf8((string) $value);
                        break;

                    default:
                        $key = self::TAG_ID_NAMES[$id] ?? sprintf('0x%02X', $id);
                        $extraTags[$key] = $value;
                        break;
                }
            } else {
                $lowerName = strtolower((string) $name);
                if ($lowerName === 'lastshared') {
                    $lastShared = (int) $value;
                } elseif (in_array($lowerName, ['artist', 'album', 'title', 'codec'], true)) {
                    $media[$lowerName] = $this->normalizeUtf8((string) $value);
                } elseif (in_array($lowerName, ['length', 'bitrate'], true)) {
                    $media[$lowerName] = (int) $value;
                } else {
                    $extraTags[(string) $name] = is_string($value) ? $this->normalizeUtf8($value) : $value;
                }
            }
        }

        $fileSize = $sizeIs64
            ? $sizeLo
            : (($sizeHi << 32) | ($sizeLo & 0xFFFFFFFF));

        $transferred = $transferredIs64
            ? $transferredLo
            : (($transferredHi << 32) | ($transferredLo & 0xFFFFFFFF));

        $extension = $this->extractExtension($filename, $fileFormat);
        $mediaCategory = $this->classifyCategory($extension, $fileType);
        $ratio = $fileSize > 0 ? ($transferred / $fileSize) : 0.0;
        $acceptRate = $requested > 0 ? ($accepted / $requested) : 0.0;
        $avgPerAccept = $accepted > 0 ? ($transferred / $accepted) : 0.0;
        $avgPerRequest = $requested > 0 ? ($transferred / $requested) : 0.0;

        $ed2kLink = sprintf(
            'ed2k://|file|%s|%d|%s|%s/',
            rawurlencode($filename),
            $fileSize,
            $hash,
            $aichHash !== '' ? 'h=' . $aichHash . '|' : ''
        );

        return [
            'index' => $index,
            'name' => $filename,
            'alt_names' => $altFilenames,
            'hash' => $hash,
            'aich_hash' => $aichHash,
            'size' => $fileSize,
            'part_count' => $partCount,
            'date' => $date,
            'transferred' => $transferred,
            'requested' => $requested,
            'accepted' => $accepted,
            'ratio' => $ratio,
            'accept_rate' => $acceptRate,
            'avg_per_accept' => $avgPerAccept,
            'avg_per_request' => $avgPerRequest,
            'extension' => $extension,
            'extension_label' => I18n::extensionLabel($extension),
            'file_type' => $fileType,
            'category' => $mediaCategory,
            'category_label' => I18n::categoryLabel($mediaCategory),
            'priority' => $priority,
            'priority_label' => I18n::priorityLabel($priority),
            'permissions' => $permissions,
            'category_id' => $category,
            'kad_publish_key' => $kadPublishKey,
            'kad_publish_src' => $kadPublishSrc,
            'kad_publish_notes' => $kadPublishNotes,
            'last_seen_complete' => $lastSeenComplete,
            'last_shared' => $lastShared,
            'comment' => $comment,
            'rating' => $rating,
            'media' => $media,
            'extra_tags' => $extraTags,
            'ed2k_link' => $ed2kLink,
        ];
    }

    /**
     * @return array{type: int, id: ?int, name: ?string, value: mixed}
     */
    private function readTag(string $data, int &$offset, int $len, int $recordIndex, int $tagIndex): array
    {
        $rawType = $this->readUint8($data, $offset, $len);

        $tagId = null;
        $tagName = null;

        if (($rawType & 0x80) !== 0) {
            $type = $rawType & 0x7F;
            $tagId = $this->readUint8($data, $offset, $len);
        } else {
            $type = $rawType;
            $nameLen = $this->readUint16($data, $offset, $len);
            if ($nameLen === 1) {
                $tagId = $this->readUint8($data, $offset, $len);
            } elseif ($nameLen > 1) {
                $tagName = $this->readBytes($data, $offset, $len, $nameLen);
            }
        }

        if ($type >= self::TAGTYPE_STR1 && $type <= self::TAGTYPE_STR22) {
            $strLen = $type - self::TAGTYPE_STR1 + 1;
            $value = $this->readBytes($data, $offset, $len, $strLen);
            return ['type' => self::TAGTYPE_STRING, 'id' => $tagId, 'name' => $tagName, 'value' => $value];
        }

        switch ($type) {
            case self::TAGTYPE_HASH16:
                $value = strtoupper(bin2hex($this->readBytes($data, $offset, $len, 16)));
                break;

            case self::TAGTYPE_STRING:
                $strLen = $this->readUint16($data, $offset, $len);
                $value = $this->readBytes($data, $offset, $len, $strLen);
                break;

            case self::TAGTYPE_UINT32:
                $value = $this->readUint32($data, $offset, $len);
                break;

            case self::TAGTYPE_FLOAT32:
                $raw = $this->readBytes($data, $offset, $len, 4);
                $unpacked = unpack('g', $raw);
                $value = $unpacked ? (float) $unpacked[1] : 0.0;
                break;

            case self::TAGTYPE_BOOL:
                $value = $this->readUint8($data, $offset, $len) !== 0;
                break;

            case self::TAGTYPE_BOOLARRAY:
                $bitCount = $this->readUint16($data, $offset, $len);
                $byteCount = intdiv($bitCount, 8) + 1;
                $value = bin2hex($this->readBytes($data, $offset, $len, $byteCount));
                break;

            case self::TAGTYPE_BLOB:
                $blobLen = $this->readUint32($data, $offset, $len);
                $value = bin2hex($this->readBytes($data, $offset, $len, $blobLen));
                break;

            case self::TAGTYPE_UINT16:
                $value = $this->readUint16($data, $offset, $len);
                break;

            case self::TAGTYPE_UINT8:
                $value = $this->readUint8($data, $offset, $len);
                break;

            case self::TAGTYPE_BSOB:
                $bsobLen = $this->readUint8($data, $offset, $len);
                $value = bin2hex($this->readBytes($data, $offset, $len, $bsobLen));
                break;

            case self::TAGTYPE_UINT64:
                $value = $this->readUint64($data, $offset, $len);
                break;

            default:
                throw new RuntimeException(sprintf(
                    'Unknown tag type 0x%02X in record #%d, tag #%d (offset 0x%X)',
                    $type,
                    $recordIndex,
                    $tagIndex,
                    $offset
                ));
        }

        return [
            'type' => $type,
            'id' => $tagId,
            'name' => $tagName,
            'value' => $value,
        ];
    }

    private function extractExtension(string $filename, string $fileFormat): string
    {
        if ($fileFormat !== '') {
            return ltrim(strtolower($fileFormat), '.');
        }
        $pos = strrpos($filename, '.');
        if ($pos === false || $pos === strlen($filename) - 1) {
            return self::NO_EXTENSION;
        }
        $ext = strtolower(substr($filename, $pos + 1));
        if (strlen($ext) > 10 || !preg_match('/^[a-z0-9]+$/', $ext)) {
            return self::NO_EXTENSION;
        }
        return $ext;
    }

    private function classifyCategory(string $ext, string $fileType): string
    {
        $map = [
            'video' => ['mkv', 'avi', 'mp4', 'mpg', 'mpeg', 'mov', 'wmv', 'flv', 'webm', 'm4v', 'ogm', 'ts', 'vob', 'rmvb', 'divx', '3gp'],
            'audio' => ['mp3', 'flac', 'ogg', 'wav', 'aac', 'm4a', 'wma', 'opus', 'ape', 'ac3', 'dts', 'mid', 'midi'],
            'archive' => ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'cbr', 'cbz', 'ace', 'cab', 'z'],
            'document' => ['pdf', 'epub', 'mobi', 'djvu', 'doc', 'docx', 'odt', 'txt', 'rtf', 'chm', 'xls', 'xlsx', 'ppt', 'pptx', 'srt', 'sub', 'ass', 'ssa', 'nfo'],
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'tiff', 'tif', 'svg', 'psd', 'ico'],
            'disc' => ['iso', 'img', 'bin', 'cue', 'nrg', 'mdf', 'mds', 'ccd', 'dmg', 'vhd', 'wbfs', 'nsp', 'xci', 'cia'],
            'program' => ['exe', 'msi', 'apk', 'deb', 'rpm', 'appimage', 'sh', 'bat', 'dll', 'jar'],
        ];

        foreach ($map as $category => $exts) {
            if (in_array($ext, $exts, true)) {
                return $category;
            }
        }

        return match (strtolower($fileType)) {
            'video' => 'video',
            'audio' => 'audio',
            'arc' => 'archive',
            'doc' => 'document',
            'image' => 'image',
            'iso' => 'disc',
            'pro' => 'program',
            default => 'other',
        };
    }

    private function normalizeUtf8(string $str): string
    {
        if ($str === '') {
            return '';
        }
        if (preg_match('//u', $str) === 1) {
            return $str;
        }
        // Fallback from Windows-1252 / ISO-8859-1 common in legacy eMule filenames
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($str, 'UTF-8', 'Windows-1252');
        }
        return utf8_encode($str);
    }

    private function readUint8(string $data, int &$offset, int $len): int
    {
        if ($offset + 1 > $len) {
            throw new RuntimeException("Unexpected EOF while reading uint8 at offset {$offset}");
        }
        $val = ord($data[$offset]);
        $offset += 1;
        return $val;
    }

    private function readUint16(string $data, int &$offset, int $len): int
    {
        if ($offset + 2 > $len) {
            throw new RuntimeException("Unexpected EOF while reading uint16 at offset {$offset}");
        }
        $unpacked = unpack('v', substr($data, $offset, 2));
        $offset += 2;
        return (int) $unpacked[1];
    }

    private function readUint32(string $data, int &$offset, int $len): int
    {
        if ($offset + 4 > $len) {
            throw new RuntimeException("Unexpected EOF while reading uint32 at offset {$offset}");
        }
        $unpacked = unpack('V', substr($data, $offset, 4));
        $offset += 4;
        return (int) $unpacked[1];
    }

    private function readUint64(string $data, int &$offset, int $len): int
    {
        if ($offset + 8 > $len) {
            throw new RuntimeException("Unexpected EOF while reading uint64 at offset {$offset}");
        }
        $unpacked = unpack('P', substr($data, $offset, 8));
        $offset += 8;
        return (int) $unpacked[1];
    }

    private function readBytes(string $data, int &$offset, int $len, int $count): string
    {
        if ($count === 0) {
            return '';
        }
        if ($offset + $count > $len) {
            throw new RuntimeException("Unexpected EOF while reading {$count} bytes at offset {$offset}");
        }
        $slice = substr($data, $offset, $count);
        $offset += $count;
        return $slice;
    }
}
