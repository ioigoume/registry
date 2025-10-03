<?php

namespace Transmogrify\Lib\Util;

use Cake\Console\ConsoleIo;

/**
 * CommandLinePrinter (Dual-area progress + message logger)
 *
 * Singleton providing a progress bar fixed on the top line while printing
 * messages (info/warn/error/debug) underneath. Uses ANSI escape codes only.
 */
class CommandLinePrinter
{
    public static ?CommandLinePrinter $instance = null;

    private ?ConsoleIo $io;
    private int $total = 0;
    private int $current = 0;
    private int $messageLines = 0; // number of newline-terminated lines printed under the bar
    private string $barColor;      // 'blue' or 'green'
    private int $barWidth;
    private bool $useColors;

    /**
     * Private constructor to enforce singleton usage. Use initialize().
     */
    private function __construct(?ConsoleIo $io = null, string $barColor = 'blue', int $barWidth = 50, bool $useColors = true)
    {
        $this->io = $io;
        $this->barColor = in_array($barColor, ['blue', 'green'], true) ? $barColor : 'blue';
        $this->barWidth = max(10, $barWidth);
        $this->useColors = $useColors;
    }

    /**
     * Initialize or reinitialize the singleton and start the progress display.
     */
    public static function initialize(?ConsoleIo $io, int $total, string $barColor = 'blue', int $barWidth = 50, bool $useColors = true): self
    {
        self::$instance = new self($io, $barColor, $barWidth, $useColors);
        self::$instance->start($total);
        return self::$instance;
    }

    /**
     * Get the current singleton instance. If not initialized, creates a default one.
     */
    public static function get(): self
    {
        if (!self::$instance) {
            self::$instance = new self(null, 'blue', 50, true);
        }
        return self::$instance;
    }

    /** Initialize the two-area layout and draw the 0% bar */
    public function start(int $total): void
    {
        $this->total = max(0, $total);
        $this->current = 0;
        $this->messageLines = 0;

        // Draw initial progress bar line (without trailing newline)
        $this->rawWrite("\r" . $this->formatBar(0));

        // Save cursor position at the end of the progress bar line
        $this->rawWrite("\033[s");

        // Move to the line below where messages begin
        $this->rawWrite(PHP_EOL);
    }

    /** Update the progress bar (0..total). Call as work advances. */
    public function update(int $current): void
    {
        $this->current = min(max(0, $current), $this->total);

        // Restore to saved position (progress bar line), redraw, save again
        $this->rawWrite("\033[u");           // restore saved cursor (bar line)
        $this->rawWrite("\r" . $this->formatBar($this->current));
        $this->rawWrite("\033[s");           // re-save position at end of bar

        // Move cursor back down to where messages continue
        if ($this->messageLines > 0) {
            $this->rawWrite("\033[" . $this->messageLines . "B\r");
        } else {
            // exactly one line below the bar is the first message line
            $this->rawWrite("\033[1B\r");
        }
    }

    /** Finish: force bar to 100% and add a newline separating it from any further output */
    public function finish(): void
    {
        $this->update($this->total);
        // Move cursor to end of messages (already there), and ensure a newline after the last message block
        $this->rawWrite(PHP_EOL);
    }

    // Convenience wrappers for messages under the bar
    public function info(string $message): void   { $this->message($message, 'info'); }
    public function warn(string $message): void   { $this->message($message, 'warn'); }
    public function error(string $message): void  { $this->message($message, 'error'); }
    public function debug(string $message): void  { $this->message($message, 'debug'); }

    /** Print a message under the bar. Handles multi-line strings. */
    public function message(string $message, string $level = 'info'): void
    {
        $lines = $this->colorizeLevel($level, $message);
        // Ensure the message ends with a newline so we can count line advances
        if ($lines === '' || substr($lines, -1) !== "\n") {
            $lines .= "\n";
        }

        $this->rawWrite($lines);

        // Count how many terminal lines were added based on newlines seen.
        // Note: This doesn’t account for soft-wrapped lines; keep messages reasonably short.
        $this->messageLines += substr_count($lines, "\n");
    }

    private function colorizeLevel(string $level, string $message): string
    {
        $level = strtolower($level);
        $prefix = '';
        $color = null;
        switch ($level) {
            case 'warn':
            case 'warning':
                $prefix = '[WARN] ';
                $color = 'yellow';
                break;
            case 'error':
                $prefix = '[ERROR] ';
                $color = 'red';
                break;
            case 'debug':
                $prefix = '[DEBUG] ';
                $color = 'cyan';
                break;
            default:
                $prefix = '[INFO] ';
                $color = null; // default terminal color
        }

        $text = $prefix . $message;
        if ($this->useColors && $color) {
            return $this->wrapColor($text, $color);
        }
        return $text;
    }

    private function formatBar(int $current): string
    {
        $total = max(1, $this->total);
        $pct = (int) floor(($current / $total) * 100);

        $width = $this->barWidth;
        $filled = (int) floor(($pct / 100) * $width);
        $remaining = max(0, $width - $filled);

        $filledStr = str_repeat('=', max(0, $filled - 1)) . ($filled > 0 ? '>' : '');
        $emptyStr = str_repeat('.', $remaining);

        $bar = sprintf('[%s%s] %3d%% (%d/%d)', $filledStr, $emptyStr, $pct, $current, $this->total);

        // Clear the line to the right to avoid remnants on shorter redraws
        $bar .= "\033[K";

        if ($this->useColors) {
            $color = $this->barColor === 'green' ? 'green' : 'blue';
            $bar = $this->wrapColor($bar, $color);
        }
        return $bar;
    }

    private function wrapColor(string $text, string $color): string
    {
        $map = [
            'red'    => '0;31',
            'green'  => '0;32',
            'yellow' => '0;33',
            'blue'   => '0;34',
            'magenta'=> '0;35',
            'cyan'   => '0;36',
        ];
        $code = $map[$color] ?? null;
        if (!$code) { return $text; }
        return "\033[{$code}m{$text}\033[0m";
    }

    private function rawWrite(string $str): void
    {
        if ($this->io) {
            // ConsoleIo::out() defaults to a trailing newline; we want raw text
            $this->io->out($str, 0);
        } else {
            // Fallback to STDOUT
            echo $str;
        }
    }
}
