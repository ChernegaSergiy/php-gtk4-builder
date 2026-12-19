<?php

declare(strict_types=1);

if (!Adw\init() || getenv('GTK_THEME') !== false) {
    throw new RuntimeException('GTK initialization failed or a theme was forced');
}

$css = new Gtk\CssProvider();
$css->loadFromPath(__DIR__ . '/assets/style.css');
$css->addToDisplay();
$window = new Gtk\Window();
$window->addCssClass('probe');
$window->present();
if (!$window->getVisible()) {
    throw new RuntimeException('Window did not open');
}

$gst = FFI::cdef(<<<'C'
    void gst_init(int *, char ***);
    void *gst_parse_launch(const char *, void *);
    int gst_element_set_state(void *, int);
    void *gst_element_get_bus(void *);
    void *gst_bus_timed_pop_filtered(void *, uint64_t, int);
    void gst_message_unref(void *);
    void gst_object_unref(void *);
C, 'libgstreamer-1.0.so.0');
$gst->gst_init(null, null);

// Half a second of 440 Hz mono PCM, without external media or encoders.
$pcm = '';
for ($i = 0; $i < 8000; ++$i) {
    $pcm .= pack('v', (int) (8000 * sin(2 * M_PI * 440 * $i / 16000)));
}
$file = __DIR__ . '/tone.wav';
file_put_contents($file, pack('a4Va8VvvVVvva4V', 'RIFF', 36 + strlen($pcm), 'WAVEfmt ', 16,
    1, 1, 16000, 32000, 2, 16, 'data', strlen($pcm)) . $pcm);
$player = $gst->gst_parse_launch('playbin uri="file://' . $file . '" audio-sink=pulsesink', null);
if (!$player) {
    throw new RuntimeException('Cannot create playbin');
}
$bus = $gst->gst_element_get_bus($player);
try {
    if (!$gst->gst_element_set_state($player, 4)) {
        throw new RuntimeException('Cannot start playback');
    }
    $eos = $gst->gst_bus_timed_pop_filtered($bus, 10_000_000_000, 1);
    if (!$eos) {
        throw new RuntimeException('Playback did not reach end of stream');
    }
    $gst->gst_message_unref($eos);
} finally {
    $gst->gst_element_set_state($player, 1);
    $gst->gst_object_unref($bus);
    $gst->gst_object_unref($player);
}
echo "GTK and WAV playback OK\n";
