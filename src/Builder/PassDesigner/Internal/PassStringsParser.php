<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner\Internal;

use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;

/**
 * Parses a pass.strings file ("key" = "value"; lines, with comments), in UTF-8 or UTF-16 with a byte order mark.
 *
 * @internal
 */
final class PassStringsParser
{
    /**
     * @return array<string, string>
     */
    public static function parse(string $content, string $filename): array
    {
        $content = self::toUtf8($content, $filename);
        $length = \strlen($content);
        $strings = [];
        $offset = 0;

        while (true) {
            self::skipWhitespaceAndComments($content, $offset, $length, $filename);
            if ($offset >= $length) {
                return $strings;
            }

            $key = self::readToken($content, $offset, $length, $filename);
            self::skipWhitespaceAndComments($content, $offset, $length, $filename);
            self::expect($content, $offset, '=', $filename);
            self::skipWhitespaceAndComments($content, $offset, $length, $filename);
            $value = self::readToken($content, $offset, $length, $filename);
            // A missing ";" is reported on the line of the value, not on the next entry.
            $end = $offset;
            self::skipWhitespaceAndComments($content, $offset, $length, $filename);
            if (';' !== ($content[$offset] ?? '')) {
                throw self::syntaxError($filename, $content, $end, 'expected ";"');
            }
            ++$offset;

            $strings[$key] = $value;
        }
    }

    private static function toUtf8(string $content, string $filename): string
    {
        if (str_starts_with($content, 'bplist')) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" is a binary property list; save it as a text .strings file.', $filename));
        }

        $encoding = match (true) {
            str_starts_with($content, "\xFF\xFE") => 'UTF-16LE',
            str_starts_with($content, "\xFE\xFF") => 'UTF-16BE',
            default => null,
        };

        if (null === $encoding) {
            $content = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content;
        } else {
            $content = substr($content, 2);
            $converted = \function_exists('mb_convert_encoding') ? mb_convert_encoding($content, 'UTF-8', $encoding) : @iconv($encoding, 'UTF-8', $content);
            if (!\is_string($converted)) {
                throw new InvalidPassDesignerTemplateException(\sprintf('Unable to convert "%s" from %s (install ext-mbstring or ext-iconv).', $filename, $encoding));
            }
            $content = $converted;
        }

        if (!preg_match('//u', $content)) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" is not valid UTF-8 or UTF-16 text.', $filename));
        }

        return $content;
    }

    private static function skipWhitespaceAndComments(string $content, int &$offset, int $length, string $filename): void
    {
        while ($offset < $length) {
            if (ctype_space($content[$offset])) {
                ++$offset;
            } elseif (str_starts_with(substr($content, $offset, 2), '//')) {
                $end = strpos($content, "\n", $offset);
                $offset = false === $end ? $length : $end + 1;
            } elseif (str_starts_with(substr($content, $offset, 2), '/*')) {
                $end = strpos($content, '*/', $offset + 2);
                if (false === $end) {
                    throw self::syntaxError($filename, $content, $offset, 'unterminated comment');
                }
                $offset = $end + 2;
            } else {
                return;
            }
        }
    }

    private static function readToken(string $content, int &$offset, int $length, string $filename): string
    {
        if ($offset >= $length) {
            throw self::syntaxError($filename, $content, $offset, 'unexpected end of file');
        }

        if ('"' !== $content[$offset]) {
            // Old-style property lists allow unquoted keys and values made of these characters.
            if (1 !== preg_match('/\G[A-Za-z0-9_$+\/:.\-]+/', $content, $m, 0, $offset)) {
                throw self::syntaxError($filename, $content, $offset, 'expected a quoted string');
            }
            $offset += \strlen($m[0]);

            return $m[0];
        }

        $value = '';
        ++$offset;
        while ($offset < $length) {
            $char = $content[$offset];
            if ('"' === $char) {
                ++$offset;

                return $value;
            }
            if ('\\' !== $char) {
                $value .= $char;
                ++$offset;

                continue;
            }

            $escaped = $content[$offset + 1] ?? '';
            if ('u' === $escaped || 'U' === $escaped) {
                $hex = substr($content, $offset + 2, 4);
                if (1 !== preg_match('/^[0-9A-Fa-f]{4}$/D', $hex)) {
                    throw self::syntaxError($filename, $content, $offset, 'invalid \U escape');
                }
                $offset += 6;
                $escape = '\u' . $hex;
                // A UTF-16 surrogate pair spans two escapes.
                if (1 === preg_match('/^[dD][89abAB]/', $hex) && 1 === preg_match('/\G\\\[uU]([dD][c-fC-F][0-9A-Fa-f]{2})/', $content, $low, 0, $offset)) {
                    $escape .= '\u' . $low[1];
                    $offset += 6;
                }
                $decoded = json_decode('"' . $escape . '"');
                $value .= \is_string($decoded) ? $decoded : "\u{FFFD}";

                continue;
            }

            // Octal escape (\101 is "A", \0 is NUL), as in old-style property lists.
            if (1 === preg_match('/\G\\\\([0-7]{1,3})/', $content, $octal, 0, $offset)) {
                $code = (int) octdec($octal[1]);
                $decoded = $code < 0x80 ? \chr($code) : json_decode(\sprintf('"\\u%04x"', $code));
                $value .= \is_string($decoded) ? $decoded : "\u{FFFD}";
                $offset += 1 + \strlen($octal[1]);

                continue;
            }

            $value .= match ($escaped) {
                'n' => "\n",
                't' => "\t",
                'r' => "\r",
                default => $escaped,
            };
            $offset += 2;
        }

        throw self::syntaxError($filename, $content, $offset, 'unterminated string');
    }

    private static function expect(string $content, int &$offset, string $char, string $filename): void
    {
        if (($content[$offset] ?? '') !== $char) {
            throw self::syntaxError($filename, $content, $offset, \sprintf('expected "%s"', $char));
        }
        ++$offset;
    }

    private static function syntaxError(string $filename, string $content, int $offset, string $message): InvalidPassDesignerTemplateException
    {
        $line = substr_count(substr($content, 0, $offset), "\n") + 1;

        return new InvalidPassDesignerTemplateException(\sprintf('Syntax error in "%s" on line %d: %s.', $filename, $line, $message));
    }
}
