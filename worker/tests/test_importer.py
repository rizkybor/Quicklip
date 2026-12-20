from quicklip.importer import TooLarge, _friendly, format_for


def test_format_prefers_1080p_then_falls_back_within_size_cap():
    fmt = format_for(8 * 1024 ** 3)
    parts = fmt.split("/")
    assert parts[0].startswith("bv*[height<=1080][ext=mp4]")
    assert any("height<=720" in p for p in parts) and any("height<=480" in p for p in parts)
    assert all("filesize<?" in p for p in parts)
    # cadangan audio dikurangi dari batas video
    assert f"filesize<?{8 * 1024 ** 3 - 400 * 1024 ** 2}" in parts[0]


def test_too_large_message_is_shown_as_is():
    msg = "Video ini lebih besar dari batas 8 GB, bahkan di kualitas terendah."
    assert _friendly(TooLarge(msg)) == msg
    assert _friendly(Exception("ERROR: " + msg)) == msg
