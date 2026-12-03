<?php
/** Boundaries of plugin troubleshooting: the must-use plugins folder, the opcode cache and the toolbar. */
function wp_opcache_invalidate($filepath, $force = false) { $GLOBALS['sitepulse_test_opcache_invalidated'][] = $filepath; return true; }

/** WordPress's direct filesystem over the disposable site, with the ways a server can fail to take a file. */
final class Sitepulse_Test_Troubleshoot_Filesystem {
    /** '' or 'mkdir', 'write' (nothing written), 'partial' (cut short), 'altered' (changed on the way). */
    public $fail = '';
    public $deleted = array();

    private function inside($path) {
        if (strpos($path, SITEPULSE_TEST_WP_ROOT . '/') !== 0 || strpos($path, '..') !== false) { throw new RuntimeException('File operation outside the disposable WordPress site: ' . $path); }
        return $path;
    }
    public function is_dir($path) { return is_dir($this->inside($path)); }
    public function mkdir($path, $mode = 0755) { return $this->fail !== 'mkdir' && mkdir($this->inside($path), $mode, true); }
    public function put_contents($path, $contents, $mode = 0644) {
        if ($this->fail === 'write') { return false; }
        if ($this->fail === 'partial') { $contents = substr($contents, 0, 20); }
        if ($this->fail === 'altered') { $contents .= "\n// changed on the way"; }
        return file_put_contents($this->inside($path), $contents) !== false;
    }
    public function delete($path, $recursive = false, $type = false) { $this->deleted[] = $path; return is_file($this->inside($path)) && unlink($path); }
}

/** The toolbar, as far as SitePulse adds to it. */
final class Sitepulse_Test_Troubleshoot_Bar {
    public $nodes = array();
    public function add_node($node) { $this->nodes[$node['id']] = $node; }
}
