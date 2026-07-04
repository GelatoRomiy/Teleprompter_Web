<?php
session_start();
require_once 'config.php';

$db = new JsonDB();

// 在 POST 处理之后、HTML 输出之前，添加 GET 支持
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'fetch_latest') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $row = $db->getLatestPrompt();
        echo json_encode($row ? [
            'content'        => $row['content'],
            'chars_per_line' => $row['chars_per_line'] ?? 0
        ] : ['content' => '', 'chars_per_line' => 0]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
    }
    exit;
}
// 如果 session 中没有内容，尝试从数据库加载一次
if (!isset($_SESSION['content']) || $_SESSION['content'] === '等待内容更新...') {
    try {
        $latest = $db->getLatestPrompt();
        if ($latest) {
            $_SESSION['content'] = $latest['content'];
            $_SESSION['font_size'] = $latest['font_size'];
            $_SESSION['speed'] = $latest['speed'];
            $_SESSION['mirror'] = $latest['mirror'];
            $_SESSION['chars_per_line'] = $latest['chars_per_line'] ?? 0;
        }
    } catch (Exception $e) {
        error_log("Failed to load initial prompt: " . $e->getMessage());
    }
}
// 处理内容更新
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'update') {
            $latest_content = $db->getLatestPrompt();

            if ($latest_content) {
                $_SESSION['content'] = $latest_content['content'];
                $_SESSION['font_size'] = $latest_content['font_size'];
                $_SESSION['speed'] = $latest_content['speed'];
                $_SESSION['mirror'] = $latest_content['mirror'];
                $_SESSION['chars_per_line'] = $latest_content['chars_per_line'] ?? 0;
            }
        } elseif ($_POST['action'] == 'save_settings') {
            $_SESSION['controls_position'] = $_POST['controls_position'] ?? 'right';
            $_SESSION['text_orientation'] = $_POST['text_orientation'] ?? 'horizontal';
            $_SESSION['text_offset'] = $_POST['text_offset'] ?? '0';
            $_SESSION['text_width'] = $_POST['text_width'] ?? '100';
            $_SESSION['bracket_speed'] = $_POST['bracket_speed'] ?? '4000';
            $_SESSION['chars_per_line'] = $_POST['chars_per_line'] ?? 0;
        } elseif ($_POST['action'] == 'update_content') {
            if (isset($_POST['content'])) {
                $newContent = $_POST['content'];

                $latest = $db->getLatestPrompt();
                if ($latest) {
                    $db->updatePrompt($latest['id'], ['content' => $newContent]);
                }

                $_SESSION['content'] = $newContent;

                header("Location: ".$_SERVER['PHP_SELF']);
                exit();
            }
        }
    }
}
// 使用会话中的内容或默认值
$content = $_SESSION['content'] ?? '等待内容更新...';
$font_size = $_SESSION['font_size'] ?? 24;
$speed = $_SESSION['speed'] ?? 50;
$mirror = $_SESSION['mirror'] ?? 0;
$controls_position = $_SESSION['controls_position'] ?? 'right';
$text_orientation = $_SESSION['text_orientation'] ?? 'horizontal';
$text_offset = $_SESSION['text_offset'] ?? '0';
$text_width = $_SESSION['text_width'] ?? '100';
$bracket_speed = $_SESSION['bracket_speed'] ?? '4000';
$chars_per_line = $_SESSION['chars_per_line'] ?? 0;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>提词器被控端 by Romiy </title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    background: #000;
    color: #fff;
    overflow: hidden;
    padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
    height: 100vh;
    display: flex;
    flex-direction: <?php echo $controls_position === 'left' ? 'row-reverse' : 'row'; ?>;
    touch-action: none;
    justify-content: space-between;
    align-items: stretch;
    gap: 15px;
}

        .prompter-container {
            flex: 1;
            position: relative;
            overflow: hidden;
            min-width: 0;
            <?php if ($text_orientation === 'vertical_left'): ?>
                transform: rotate(-90deg);
                transform-origin: center center;
            <?php elseif ($text_orientation === 'vertical_right'): ?>
                transform: rotate(90deg);
                transform-origin: center center;
            <?php elseif ($text_orientation === 'upside_down'): ?>
                transform: rotate(180deg);
                transform-origin: center center;
            <?php endif; ?>
        }

        .prompter-content {
            position: absolute;
            width: <?php echo $text_width; ?>%;
            text-align: left;
            white-space: pre-wrap;
            line-height: 1;
            transition: transform 0.1s linear;
            touch-action: pan-y;
            left: <?php echo $text_offset; ?>px;
            left: 50%;
            transform: translateX(-50%);
        }

        .mirror {
            transform: translateX(-50%) scaleX(-1);
        }

        .controls {
            width: 80px;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            flex-direction: column;
            padding: 10px 5px;
            z-index: 10;
            flex-shrink: 0;
            overflow-y: auto;
            max-height: 100vh;
        }

        .jump-buttons-container {
            width: 100%;
            margin-bottom: 10px;
            max-height: 150px;
            overflow-y: auto;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            padding-bottom: 10px;
        }

        .jump-buttons-title {
            font-size: 12px;
            color: #ccc;
            margin-bottom: 5px;
            text-align: center;
        }

        .jump-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            justify-content: center;
        }

        .jump-btn {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 4px;
            padding: 4px 8px;
            font-size: 12px;
            cursor: pointer;
            transition: background 0.2s;
            min-width: 40px;
            text-align: center;
        }

        .jump-btn:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .jump-btn.active {
            background: #007AFF;
            border-color: #007AFF;
        }

        @media (max-width: 768px) {
            body {
                gap: 10px;
                padding-left: 5px;
                padding-right: 5px;
            }

            .controls {
                width: 70px;
            }

            .prompter-container {
                max-width: calc(100% - 80px);
            }

            .jump-buttons-container {
                max-height: 120px;
            }

            .jump-btn {
                font-size: 11px;
                padding: 3px 6px;
                min-width: 35px;
            }
        }

        .control-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 5px;
            margin-bottom: 10px;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s;
        }

        .control-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        .control-btn.active {
            background: #007AFF;
        }

        .slider-control {
            margin-top: auto;
            margin-bottom: 10px;
            text-align: center;
        }

        .slider-control input {
            width: 100%;
            margin: 5px 0;
        }

        .slider-display {
            font-size: 12px;
            margin-bottom: 5px;
        }

        .progress-bar {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 3px;
            background: rgba(255, 255, 255, 0.2);
            z-index: 5;
        }

        .progress-indicator {
            height: 100%;
            width: 0;
            background: #34C759;
            transition: width 0.1s linear;
        }

        .settings-panel {
            display: none;
            position: absolute;
            top: 5px;
            <?php echo $controls_position === 'left' ? 'left: 90px;' : 'right: 90px;'; ?>
            background: rgba(0, 0, 0, 0.9);
            padding: 5px;
            border-radius: 10px;
            z-index: 20;
            width: 320px;
            border: 1px solid #444;
        }

        .settings-panel h3 {
            margin-bottom: 15px;
            text-align: center;
            font-size: 16px;
        }

        .settings-columns {
            display: flex;
            gap: 15px;
        }

        .settings-column {
            flex: 1;
        }

        .settings-option {
            margin-bottom: 12px;
        }

        .settings-option label {
            display: block;
            margin-bottom: 5px;
            font-size: 12px;
            color: #ccc;
        }

        .settings-option input[type="number"] {
            width: 100%;
            padding: 6px;
            border-radius: 4px;
            border: 1px solid #555;
            background: #333;
            color: white;
            font-size: 12px;
        }

        .settings-option select {
            width: 100%;
            padding: 6px;
            border-radius: 4px;
            border: 1px solid #555;
            background: #333;
            color: white;
            font-size: 12px;
        }

        .settings-option small {
            color: #888;
            font-size: 10px;
            display: block;
            margin-top: 3px;
        }

        .settings-footer {
            margin-top: 15px;
            text-align: center;
            border-top: 1px solid #444;
            padding-top: 10px;
        }

        @media (max-width: 768px) {
            .controls {
                width: 70px;
            }

            .control-btn {
                padding: 8px 5px;
                font-size: 12px;
            }

            .settings-panel {
                width: 280px;
                left: 10px;
                right: 10px;
                margin: 0 auto;
            }
        }

        .key-hint {
            position: fixed;
            bottom: 10px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0,0,0,0.7);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 12px;
            color: #ccc;
            z-index: 1000;
        }
        .prompter-content-wrapper {
    position: relative;
    width: 100%;
    height: 100%;
}

.prompter-content-edit {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    z-index: 10;
}
    </style>
</head>
<body>
    <div id="rotateHint" style="
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(0, 0, 0, 0.9);
    color: white;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    z-index: 9999;
    font-size: 18px;
    text-align: center;
    padding: 20px;
">
    <div style="font-size: 24px; margin-bottom: 20px;">请将手机旋转至横屏模式</div>
    <div style="font-size: 14px; margin-top: 10px; opacity: 0.8;">以获得最佳使用体验</div>
</div>
    <div class="prompter-container">
<div class="prompter-content-wrapper">
<div class="prompter-content <?php echo $mirror ? 'mirror' : ''; ?>" id="prompterTextDisplay" style="font-size: <?php echo $font_size; ?>px;" onclick="handleTextClick(event)" ondblclick="handleTextDblClick(event)">
        <?php echo htmlspecialchars($content); ?>
    </div>
    <textarea class="prompter-content-edit"
              id="prompterTextEdit"
              style="display: none; font-size: <?php echo $font_size; ?>px; width: 100%; height: 100%;
                     background: rgba(0,0,0,0.8); color: #fff; border: none;
                     resize: none; outline: none; padding: 10px;
                     line-height: 1; white-space: pre-wrap;
                     font-family: inherit; position: absolute; top: 0; left: 0;"
              onblur="disableTextEdit()"
              onkeydown="handleTextEditKeyDown(event)"><?php echo htmlspecialchars($content); ?></textarea>
</div>

        <div class="progress-bar">
            <div class="progress-indicator" id="progressIndicator"></div>
        </div>
    </div>

    <div class="controls">
        <div class="jump-buttons-container" id="jumpButtonsContainer">
            <div class="jump-buttons-title">跳转标记</div>
            <div class="jump-buttons" id="jumpButtons">
            </div>
        </div>

        <button class="control-btn" id="playPauseBtn">播放</button>
        <button class="control-btn" id="reverseBtn">反向</button>
        <button class="control-btn" id="mirrorBtn">镜像</button>
        <button class="control-btn" id="stopBtn">停止</button>
         <button class="control-btn" id="settingsBtn">设置</button>
        <div class="slider-control">
            <div class="slider-display">速度: <span id="speedValue"><?php echo $speed; ?></span></div>
            <input type="range" id="speedSlider" min="200" max="12000" value="<?php echo $speed; ?>">
        </div>
        <div class="slider-control">
            <div class="slider-display">字号: <span id="fontSizeValue"><?php echo $font_size; ?></span>px</div>
            <input type="range" id="fontSizeSlider" min="10" max="380" value="<?php echo $font_size; ?>">
        </div>

        <button class="control-btn" id="updateBtn">更新内容</button>
    </div>

    <div class="settings-panel" id="settingsPanel">
        <h3>提词器设置</h3>

        <div class="settings-columns">
            <div class="settings-column">
                <div class="settings-option">
                    <label>控制面板位置</label>
                    <select id="controlsPosition">
                        <option value="left" <?php echo $controls_position === 'left' ? 'selected' : ''; ?>>左侧</option>
                        <option value="right" <?php echo $controls_position === 'right' ? 'selected' : ''; ?>>右侧</option>
                    </select>
                </div>

                <div class="settings-option">
                    <label>滚动框朝向</label>
                    <select id="textOrientation">
                        <option value="horizontal" <?php echo $text_orientation === 'horizontal' ? 'selected' : ''; ?>>水平（正常）</option>
                        <option value="vertical_left" <?php echo $text_orientation === 'vertical_left' ? 'selected' : ''; ?>>垂直（向左旋转）</option>
                        <option value="vertical_right" <?php echo $text_orientation === 'vertical_right' ? 'selected' : ''; ?>>垂直（向右旋转）</option>
                        <option value="upside_down" <?php echo $text_orientation === 'upside_down' ? 'selected' : ''; ?>>倒置（180°）</option>
                    </select>
                </div>
<div class="settings-option">
    <label>操作模式</label>
    <select id="operationMode">
        <option value="touch">触摸模式</option>
        <option value="mouse">鼠标模式</option>
    </select>
    <small>触摸模式：触摸滑动控制；鼠标模式：左键播放暂停，滚轮滚动</small>
</div>
                <div class="settings-option">
                    <label>水平偏移 (px)</label>
                    <input type="range" id="textOffsetSlider" min="-500" max="500" value="<?php echo $text_offset; ?>">
                    <small>当前: <span id="textOffsetValue"><?php echo $text_offset; ?></span>px</small>
                </div>

                <div class="settings-option">
                    <label>字幕宽度 (%)</label>
                    <input type="range" id="textWidthSlider" min="30" max="100" value="<?php echo $text_width; ?>">
                    <small>当前: <span id="textWidthValue"><?php echo $text_width; ?></span>%</small>
                </div>
            </div>

            <div class="settings-column">
                <div class="settings-option">
                    <label>滚动方向</label>
                    <select id="scrollDirection">
                        <option value="normal">正向（从下往上）</option>
                        <option value="reverse">倒向（从上往下）</option>
                    </select>
                    <small>控制文字滚动方向</small>
                </div>

                <div class="settings-option">
                    <label>【】按键滚动速度</label>
                    <input type="range" id="bracketSpeedSlider" min="1000" max="10000" value="<?php echo $bracket_speed; ?>">
                    <small>当前: <span id="bracketSpeedValue"><?php echo $bracket_speed; ?></span></small>
                </div>

                <div class="settings-option">
                    <label>每行字数控制</label>
                    <input type="number" id="charsPerLine" min="0" max="100" value="<?php echo $chars_per_line; ?>">
                    <small>0=禁用，设置后自动调整字号（手动调整字号会禁用此功能）</small>
                </div>
            </div>
        </div>

        <div class="settings-footer">
            <button class="control-btn" id="saveSettingsBtn" style="width: 100%;">保存设置</button>
        </div>
    </div>

    <div class="key-hint" id="keyHint">
        使用 [ 和 ] 键控制滚动（长按持续滚动）
    </div>

<script>
    let isPlaying = false;
    let isReversed = false;
    let isMirrored = <?php echo $mirror ? 'true' : 'false'; ?>;
    let scrollPosition = 0;
    let scrollSpeed = <?php echo $speed; ?>;
    let scrollInterval;
    let maxScrollHeight = 0;
    let isDragging = false;
    let startY = 0;
    let startScrollPosition = 0;
    let isEditing = false;

    let bracketScrollInterval = null;
    let bracketScrollSpeed = <?php echo $bracket_speed; ?>;

    let charsPerLine = <?php echo $chars_per_line; ?>;
    let isAutoFontSize = charsPerLine > 0;
    let isBracketLongPress = false;
    let bracketLongPressTimer = null;
    let bracketLongPressInterval = null;
    let bracketScrollDirection = 0;

    let markers = {};
    let currentMarker = null;

const prompterText = document.getElementById('prompterTextDisplay');
    const prompterContainer = document.querySelector('.prompter-container');
    const playPauseBtn = document.getElementById('playPauseBtn');
    const reverseBtn = document.getElementById('reverseBtn');
    const mirrorBtn = document.getElementById('mirrorBtn');
    const stopBtn = document.getElementById('stopBtn');
    const fontSizeSlider = document.getElementById('fontSizeSlider');
    const fontSizeValue = document.getElementById('fontSizeValue');
    const speedSlider = document.getElementById('speedSlider');
    const speedValue = document.getElementById('speedValue');
    const updateBtn = document.getElementById('updateBtn');
    const progressIndicator = document.getElementById('progressIndicator');
    const settingsBtn = document.getElementById('settingsBtn');
    const settingsPanel = document.getElementById('settingsPanel');
    const controlsPosition = document.getElementById('controlsPosition');
    const textOrientation = document.getElementById('textOrientation');
    const scrollDirection = document.getElementById('scrollDirection');
    const textOffsetSlider = document.getElementById('textOffsetSlider');
    const textOffsetValue = document.getElementById('textOffsetValue');
    const textWidthSlider = document.getElementById('textWidthSlider');
    const textWidthValue = document.getElementById('textWidthValue');
    const bracketSpeedSlider = document.getElementById('bracketSpeedSlider');
    const bracketSpeedValue = document.getElementById('bracketSpeedValue');
    const saveSettingsBtn = document.getElementById('saveSettingsBtn');
    const keyHint = document.getElementById('keyHint');
    const rotateHint = document.getElementById('rotateHint');
    const charsPerLineInput = document.getElementById('charsPerLine');

    const jumpButtonsContainer = document.getElementById('jumpButtonsContainer');
    const jumpButtons = document.getElementById('jumpButtons');

    const audioElement = new Audio();
    audioElement.src = 'data:audio/wav;base64,UklGRl9vT19XQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YUcA';
    audioElement.loop = true;
    audioElement.volume = 0.001;

    function checkOrientation() {
        if (window.innerHeight > window.innerWidth) {
            rotateHint.style.display = 'flex';
        } else {
            rotateHint.style.display = 'none';
        }
    }

    checkOrientation();

    window.addEventListener('resize', checkOrientation);
    window.addEventListener('orientationchange', function() {
        setTimeout(checkOrientation, 100);
    });

    function togglePlayPause() {
        console.log('togglePlayPause called, current state:', isPlaying);

        if (!isPlaying) {
            startScrolling();
            playPauseBtn.textContent = '暂停';
            playPauseBtn.classList.add('active');
            audioElement.play().catch(e => console.log('音频播放被阻止:', e));
        } else {
            stopScrolling();
            playPauseBtn.textContent = '播放';
            playPauseBtn.classList.remove('active');
            audioElement.pause();
        }
        updateMediaSessionState();
    }

    function startScrolling() {
        console.log('开始滚动');
        isPlaying = true;

        if (scrollPosition === 0 || scrollPosition === maxScrollHeight) {
            if (scrollDirection.value === 'reverse') {
                scrollPosition = maxScrollHeight;
                isReversed = true;
            } else {
                scrollPosition = 0;
                isReversed = false;
            }
        }

        reverseBtn.classList.toggle('active', isReversed);

        scrollInterval = setInterval(function() {
            if (!isDragging) {
                const direction = isReversed ? -1 : 1;
                scrollPosition += (scrollSpeed / 500) * direction;

                if (scrollPosition < 0) {
                    scrollPosition = 0;
                    if (isReversed) stopScrolling();
                } else if (scrollPosition > maxScrollHeight) {
                    scrollPosition = maxScrollHeight;
                    if (!isReversed) stopScrolling();
                }

                updateScrollPosition();
                updateActiveMarker();
            }
        }, 50);
    }

    function stopScrolling() {
        console.log('停止滚动');
        isPlaying = false;
        if (scrollInterval) {
            clearInterval(scrollInterval);
        }
    }

    function updateScrollPosition() {
        prompterText.style.transform = `translateX(-50%) translateY(-${scrollPosition}px) ${isMirrored ? 'scaleX(-1)' : ''}`;
        updateProgressBar();
    }

    function calculateMaxScrollHeight() {
        const prompterText = document.getElementById('prompterTextDisplay');
        if (!prompterText) {
            console.error('无法找到 prompterTextDisplay 元素');
            return;
        }

        const contentHeight = prompterText.scrollHeight;
        const containerHeight = prompterText.parentElement.clientHeight;
        maxScrollHeight = Math.max(0, contentHeight - containerHeight);
        console.log('计算最大滚动高度:', maxScrollHeight);
    }

    function updateProgressBar() {
        const progress = maxScrollHeight > 0 ? (scrollPosition / maxScrollHeight) * 100 : 0;
        progressIndicator.style.width = `${progress}%`;
    }

    function startBracketScroll(direction) {
        if (bracketScrollInterval) {
            clearInterval(bracketScrollInterval);
        }

        if (isPlaying) {
            stopScrolling();
            playPauseBtn.textContent = '播放';
            playPauseBtn.classList.remove('active');
        }

        bracketScrollInterval = setInterval(() => {
            scrollPosition += (bracketScrollSpeed / 100) * direction;

            scrollPosition = Math.max(0, Math.min(scrollPosition, maxScrollHeight));

            updateScrollPosition();
            updateActiveMarker();

            showNotification(direction > 0 ? '向下滚动中...' : '向上滚动中...');
        }, 50);
    }

    function stopBracketScroll() {
        if (bracketScrollInterval) {
            clearInterval(bracketScrollInterval);
            bracketScrollInterval = null;
        }
    }

    function setupMediaSession() {
        if ('mediaSession' in navigator) {
            navigator.mediaSession.metadata = new MediaMetadata({
                title: '提词器控制',
                artist: '远程操作'
            });

            navigator.mediaSession.setActionHandler('play', () => {
                console.log('耳机播放按钮触发');
                if (!isPlaying) {
                    togglePlayPause();
                    showNotification('耳机播放按钮触发');
                }
            });

            navigator.mediaSession.setActionHandler('pause', () => {
                console.log('耳机暂停按钮触发');
                if (isPlaying) {
                    togglePlayPause();
                    showNotification('耳机暂停按钮触发');
                }
            });
        }
    }

    function updateMediaSessionState() {
        if ('mediaSession' in navigator) {
            navigator.mediaSession.playbackState = isPlaying ? 'playing' : 'paused';
        }
    }

    function showNotification(message) {
        const notification = document.createElement('div');
        notification.style.position = 'fixed';
        notification.style.top = '20px';
        notification.style.left = '50%';
        notification.style.transform = 'translateX(-50%)';
        notification.style.backgroundColor = 'rgba(0,0,0,0.7)';
        notification.style.color = 'white';
        notification.style.padding = '10px 20px';
        notification.style.borderRadius = '20px';
        notification.style.zIndex = '1000';
        notification.style.fontSize = '14px';
        notification.textContent = message;
        document.body.appendChild(notification);

        setTimeout(() => {
            notification.style.opacity = '0';
            setTimeout(() => notification.remove(), 300);
        }, 1500);
    }

    function initAudioControl() {
        const activateAudio = () => {
            audioElement.play()
                .then(() => {
                    console.log('音频控制已激活');
                    setInterval(() => {
                        if (!document.hidden) {
                            audioElement.play().catch(e => {});
                        }
                    }, 1000);
                })
                .catch(e => console.log('音频初始化失败:', e));
        };

        document.addEventListener('click', activateAudio, { once: true });
        document.addEventListener('touchstart', activateAudio, { once: true });
    }

    function updateCharsPerLine() {
        const value = parseInt(charsPerLineInput.value) || 0;

        if (value > 0) {
            charsPerLine = value;
            isAutoFontSize = true;
            calculateAutoFontSize();
            showNotification(`每行字数: ${value}`);
        } else {
            charsPerLine = 0;
            isAutoFontSize = false;
            showNotification('已禁用每行字数控制');
        }
    }

    function calculateAutoFontSize() {
        if (!isAutoFontSize || charsPerLine <= 0) return;

        const container = document.querySelector('.prompter-container');
        const containerWidth = container.clientWidth * (parseInt(textWidthSlider.value) / 100);

        const tempText = document.createElement('div');
        tempText.style.fontSize = '100px';
        tempText.style.position = 'absolute';
        tempText.style.visibility = 'hidden';
        tempText.style.whiteSpace = 'nowrap';
        tempText.textContent = '中'.repeat(charsPerLine);

        document.body.appendChild(tempText);
        const textWidth = tempText.scrollWidth;
        document.body.removeChild(tempText);

        const scaleFactor = containerWidth / textWidth;
        const calculatedSize = Math.floor(100 * scaleFactor);

        const finalSize = Math.max(10, Math.min(calculatedSize, 380));

        fontSizeSlider.value = finalSize;
        fontSizeValue.textContent = finalSize;
        prompterText.style.fontSize = finalSize + 'px';

        calculateMaxScrollHeight();
        updateProgressBar();

        extractMarkers();
    }

    function adjustFontSize(change) {
        if (isAutoFontSize) {
            isAutoFontSize = false;
            charsPerLine = 0;
            charsPerLineInput.value = 0;
            showNotification('已切换到手动字号控制');
        }

        const currentSize = parseInt(fontSizeSlider.value);
        let newSize = currentSize + change;

        newSize = Math.max(parseInt(fontSizeSlider.min),
                          Math.min(newSize, parseInt(fontSizeSlider.max)));

        if (newSize !== currentSize) {
            fontSizeSlider.value = newSize;
            fontSizeValue.textContent = newSize;
            prompterText.style.fontSize = newSize + 'px';
            calculateMaxScrollHeight();
            updateProgressBar();

            extractMarkers();

            showNotification(`字号: ${newSize}px`);
        }
    }

    function adjustSpeed(change) {
        const currentSpeed = parseInt(speedSlider.value);
        let newSpeed = currentSpeed + change;

        newSpeed = Math.max(parseInt(speedSlider.min),
                           Math.min(newSpeed, parseInt(speedSlider.max)));

        if (newSpeed !== currentSpeed) {
            speedSlider.value = newSpeed;
            speedValue.textContent = newSpeed;
            scrollSpeed = newSpeed;

            if (isPlaying) {
                stopScrolling();
                startScrolling();
            }
            showNotification(`速度: ${newSpeed}`);
        }
    }

    function updateTextStyles() {
        prompterText.style.left = textOffsetSlider.value + 'px';
        calculateMaxScrollHeight();
        updateProgressBar();
    }

    function updateTextWidth() {
        const width = textWidthSlider.value;
        textWidthValue.textContent = width;
        prompterText.style.width = width + '%';
        calculateMaxScrollHeight();
        updateProgressBar();

        if (isAutoFontSize) {
            calculateAutoFontSize();
        }

        extractMarkers();
    }

    function updateOrientation() {
        const orientation = textOrientation.value;
        prompterContainer.style.transform = '';
        prompterContainer.style.transformOrigin = 'center center';

        switch(orientation) {
            case 'vertical_left':
                prompterContainer.style.transform = 'rotate(-90deg)';
                break;
            case 'vertical_right':
                prompterContainer.style.transform = 'rotate(90deg)';
                break;
            case 'upside_down':
                prompterContainer.style.transform = 'rotate(180deg)';
                break;
            default:
                break;
        }

        setTimeout(() => {
            calculateMaxScrollHeight();
            updateProgressBar();

            if (isAutoFontSize) {
                calculateAutoFontSize();
            }
        }, 100);
    }

    function extractMarkers() {
        const text = prompterText.textContent || prompterText.innerText;
        const markerRegex = /#(\d+)/g;
        markers = {};

        jumpButtons.innerHTML = '';

        let match;
        while ((match = markerRegex.exec(text)) !== null) {
            const markerId = match[1];
            const markerText = match[0];
            const markerIndex = match.index;

            const tempSpan = document.createElement('span');
            tempSpan.style.fontSize = prompterText.style.fontSize;
            tempSpan.style.fontFamily = window.getComputedStyle(prompterText).fontFamily;
            tempSpan.style.lineHeight = '1';
            tempSpan.style.position = 'absolute';
            tempSpan.style.visibility = 'hidden';
            tempSpan.style.whiteSpace = 'pre-wrap';
            tempSpan.textContent = text.substring(0, markerIndex + markerText.length);

            document.body.appendChild(tempSpan);
            const scrollTop = tempSpan.scrollHeight;
            document.body.removeChild(tempSpan);

            markers[markerId] = scrollTop;

            const button = document.createElement('button');
            button.className = 'jump-btn';
            button.textContent = '跳转#' + markerId;
            button.dataset.markerId = markerId;
            button.addEventListener('click', function() {
                jumpToMarker(markerId);
            });

            jumpButtons.appendChild(button);
        }

        if (Object.keys(markers).length === 0) {
            jumpButtonsContainer.style.display = 'none';
        } else {
            jumpButtonsContainer.style.display = 'block';
        }

        console.log('提取到的标记:', markers);
    }

    function jumpToMarker(markerId) {
        if (markers[markerId] !== undefined) {
            scrollPosition = Math.min(markers[markerId], maxScrollHeight);
            updateScrollPosition();

            updateActiveMarker();

            showNotification(`已跳转到标记 #${markerId}`);

            if (isPlaying) {
                togglePlayPause();
            }
        }
    }

    function updateActiveMarker() {
        document.querySelectorAll('.jump-btn').forEach(btn => {
            btn.classList.remove('active');
        });

        let closestMarker = null;
        let minDistance = Infinity;

        for (const markerId in markers) {
            const distance = Math.abs(scrollPosition - markers[markerId]);
            if (distance < minDistance) {
                minDistance = distance;
                closestMarker = markerId;
            }
        }

        if (closestMarker && minDistance < 50) {
            const activeButton = document.querySelector(`.jump-btn[data-marker-id="${closestMarker}"]`);
            if (activeButton) {
                activeButton.classList.add('active');
                currentMarker = closestMarker;
            }
        } else {
            currentMarker = null;
        }
    }

    function setupEventListeners() {
        playPauseBtn.addEventListener('click', function(e) {
            console.log('播放按钮被点击');
            e.stopPropagation();
            togglePlayPause();
        });

        reverseBtn.addEventListener('click', function() {
            isReversed = !isReversed;
            reverseBtn.classList.toggle('active', isReversed);
            console.log('反向状态:', isReversed);
        });

        mirrorBtn.addEventListener('click', function() {
            isMirrored = !isMirrored;
            prompterText.classList.toggle('mirror', isMirrored);
            mirrorBtn.classList.toggle('active', isMirrored);
            console.log('镜像状态:', isMirrored);
        });

        stopBtn.addEventListener('click', function() {
            stopScrolling();
            scrollPosition = scrollDirection.value === 'reverse' ? maxScrollHeight : 0;
            updateScrollPosition();
            playPauseBtn.textContent = '播放';
            playPauseBtn.classList.remove('active');
            console.log('停止按钮被点击');
        });

        fontSizeSlider.addEventListener('input', function() {
            if (isAutoFontSize) {
                isAutoFontSize = false;
                charsPerLine = 0;
                charsPerLineInput.value = 0;
                showNotification('已切换到手动字号控制');
            }

            const size = this.value;
            fontSizeValue.textContent = size;
            prompterText.style.fontSize = size + 'px';
            calculateMaxScrollHeight();
            updateProgressBar();

            extractMarkers();

            console.log('字号调整为:', size);
        });

        speedSlider.addEventListener('input', function() {
            scrollSpeed = this.value;
            speedValue.textContent = scrollSpeed;
            console.log('速度调整为:', scrollSpeed);

            if (isPlaying) {
                stopScrolling();
                startScrolling();
            }
        });

        let clickTimer = null;
        const DBLCLICK_DELAY = 300;

        function handleTextClick(event) {
            if (isEditing) return;
            clickTimer = setTimeout(() => {
                togglePlayPause();
            }, DBLCLICK_DELAY);
        }

        function handleTextDblClick(event) {
            event.preventDefault();
            event.stopPropagation();
            if (clickTimer) {
                clearTimeout(clickTimer);
                clickTimer = null;
            }
            enableTextEdit();
        }

        const progressBar = document.querySelector('.progress-bar');
        const progressIndicator = document.getElementById('progressIndicator');

        let isDraggingProgress = false;

        progressIndicator.addEventListener('mousedown', startDragProgress);
        progressIndicator.addEventListener('touchstart', startDragProgress, { passive: false });

        document.addEventListener('mousemove', dragProgress);
        document.addEventListener('touchmove', dragProgress, { passive: false });

        document.addEventListener('mouseup', endDragProgress);
        document.addEventListener('touchend', endDragProgress);

        function startDragProgress(e) {
            isDraggingProgress = true;
            e.preventDefault();
        }

        function dragProgress(e) {
            if (!isDraggingProgress) return;
            e.preventDefault();

            const clientY = e.clientY || (e.touches && e.touches[0].clientY);
            if (clientY === undefined) return;

            const rect = progressBar.getBoundingClientRect();
            const barHeight = rect.height;
            const barTop = rect.top + window.scrollY;

            const y = clientY - barTop;
            let progress = Math.max(0, Math.min(1, (barHeight - y) / barHeight));

            if (maxScrollHeight > 0) {
                scrollPosition = progress * maxScrollHeight;
                updateScrollPosition();
                updateProgressBar();
                updateActiveMarker();
            }
        }

        function endDragProgress() {
            isDraggingProgress = false;
        }

        function performSingleWheelScroll(direction) {
            scrollPosition += (bracketScrollSpeed / 37) * direction;

            scrollPosition = Math.max(0, Math.min(scrollPosition, maxScrollHeight));

            updateScrollPosition();
            updateActiveMarker();
        }

        let wheelScrollTimer = null;
        const WHEEL_STOP_DELAY = 150;

        prompterText.addEventListener('wheel', (e) => {
            e.preventDefault();

            const direction = e.deltaY < 0 ? -1 : 1;

            if (wheelScrollTimer) {
                clearTimeout(wheelScrollTimer);
                wheelScrollTimer = null;
            }

            console.log('滚轮触发，方向:', direction);
            performSingleWheelScroll(direction);

            wheelScrollTimer = setTimeout(() => {
                console.log('滚轮停止，停止滚动');
            }, WHEEL_STOP_DELAY);
        }, { passive: false });

        textOffsetSlider.addEventListener('input', function() {
            const offset = this.value;
            textOffsetValue.textContent = offset;
            updateTextStyles();
        });

        textWidthSlider.addEventListener('input', updateTextWidth);

        bracketSpeedSlider.addEventListener('input', function() {
            bracketScrollSpeed = this.value;
            bracketSpeedValue.textContent = bracketScrollSpeed;
            console.log('[]按键滚动速度调整为:', bracketScrollSpeed);
        });

        textOrientation.addEventListener('change', updateOrientation);

        charsPerLineInput.addEventListener('change', updateCharsPerLine);

        document.addEventListener('keydown', (e) => {
            if (isEditing) {
                return;
            }

            console.log('按键按下:', e.key, e.code);

            if (e.code === 'Space' || e.code === 'Numpad0' || e.code === 'Numpad5' || e.key === ' ') {
                e.preventDefault();
                console.log('空格键被按下');
                togglePlayPause();
                showNotification('空格键触发');
            }

            if (e.key === '[' || e.code === 'BracketLeft' || e.code === 'Numpad8') {
                e.preventDefault();
                handleBracketKeyPress(-1);
            }

            if (e.key === ']' || e.code === 'BracketRight' || e.code === 'Numpad2') {
                e.preventDefault();
                handleBracketKeyPress(1);
            }

            switch(e.code) {
                case 'ArrowRight':
                case 'Digit6':
                case 'Numpad6':
                    e.preventDefault();
                    adjustFontSize(2);
                    break;

                case 'ArrowLeft':
                case 'Digit4':
                case 'Numpad4':
                    e.preventDefault();
                    adjustFontSize(-2);
                    break;

                case 'ArrowUp':
                case 'Digit9':
                case 'Numpad9':
                    e.preventDefault();
                    adjustSpeed(500);
                    break;

                case 'ArrowDown':
                case 'Digit7':
                case 'Numpad7':
                    e.preventDefault();
                    adjustSpeed(-500);
                    break;

                case 'Slash':
                case 'NumpadDivide':
                    e.preventDefault();
                    isReversed = !isReversed;
                    reverseBtn.classList.toggle('active', isReversed);
                    showNotification(`播放方向: ${isReversed ? '反向' : '正向'}`);
                    break;

                case 'KeyP':
                case 'Keyp':
                case 'Digit1':
                case 'Numpad1':
                    e.preventDefault();
                    isMirrored = !isMirrored;
                    prompterText.classList.toggle('mirror', isMirrored);
                    mirrorBtn.classList.toggle('active', isMirrored);
                    showNotification(`镜像: ${isMirrored ? '开启' : '关闭'}`);
                    break;

                case 'KeyR':
                case 'Keyr':
                case 'Digit3':
                case 'Numpad3':
                    e.preventDefault();
                    updateContent();
                    break;
            }
        });

        function handleBracketKeyPress(direction) {
            singleBracketScroll(direction);

            if (!isBracketLongPress) {
                isBracketLongPress = true;
                bracketScrollDirection = direction;

                bracketLongPressTimer = setTimeout(() => {
                    startBracketLongPressScroll(direction);
                }, 10);
            }
        }

        function singleBracketScroll(direction) {
            scrollPosition += (bracketScrollSpeed / 100) * direction;
            scrollPosition = Math.max(0, Math.min(scrollPosition, maxScrollHeight));
            updateScrollPosition();
            updateActiveMarker();
            showNotification(direction > 0 ? '向下滚动一点' : '向上滚动一点');
        }

        function startBracketLongPressScroll(direction) {
            stopBracketLongPressScroll();

            bracketLongPressInterval = setInterval(() => {
                singleBracketScroll(direction);
            }, 10);
        }

        document.addEventListener('keyup', (e) => {
            if (e.key === '[' || e.code === 'BracketLeft' ||
                e.key === ']' || e.code === 'BracketRight') {

                isBracketLongPress = false;
                stopBracketLongPressScroll();

                if (bracketLongPressTimer) {
                    clearTimeout(bracketLongPressTimer);
                    bracketLongPressTimer = null;
                }

                console.log('[]键释放，停止长按滚动');
            }
        });

        function stopBracketLongPressScroll() {
            if (bracketLongPressInterval) {
                clearInterval(bracketLongPressInterval);
                bracketLongPressInterval = null;
            }
        }

        function updateContent() {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = '';

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'action';
            input.value = 'update';

            form.appendChild(input);
            document.body.appendChild(form);
            form.submit();
            showNotification('正在更新内容...');
        }

        settingsBtn.addEventListener('click', function() {
            settingsPanel.style.display = settingsPanel.style.display === 'block' ? 'none' : 'block';
        });

        document.addEventListener('click', function(e) {
            if (!settingsPanel.contains(e.target) && e.target !== settingsBtn) {
                settingsPanel.style.display = 'none';
            }
        });

        saveSettingsBtn.addEventListener('click', function() {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = '';

            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'save_settings';

            const positionInput = document.createElement('input');
            positionInput.type = 'hidden';
            positionInput.name = 'controls_position';
            positionInput.value = controlsPosition.value;

            const orientationInput = document.createElement('input');
            orientationInput.type = 'hidden';
            orientationInput.name = 'text_orientation';
            orientationInput.value = textOrientation.value;

            const offsetInput = document.createElement('input');
            offsetInput.type = 'hidden';
            offsetInput.name = 'text_offset';
            offsetInput.value = textOffsetSlider.value;

            const widthInput = document.createElement('input');
            widthInput.type = 'hidden';
            widthInput.name = 'text_width';
            widthInput.value = textWidthSlider.value;

            const bracketSpeedInput = document.createElement('input');
            bracketSpeedInput.type = 'hidden';
            bracketSpeedInput.name = 'bracket_speed';
            bracketSpeedInput.value = bracketSpeedSlider.value;

            const charsPerLineInputVal = document.createElement('input');
            charsPerLineInputVal.type = 'hidden';
            charsPerLineInputVal.name = 'chars_per_line';
            charsPerLineInputVal.value = document.getElementById('charsPerLine').value;

            form.appendChild(actionInput);
            form.appendChild(positionInput);
            form.appendChild(orientationInput);
            form.appendChild(offsetInput);
            form.appendChild(widthInput);
            form.appendChild(bracketSpeedInput);
            form.appendChild(charsPerLineInputVal);
            document.body.appendChild(form);
            form.submit();
        });

        updateBtn.addEventListener('click', function() {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = '';

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'action';
            input.value = 'update';

            form.appendChild(input);
            document.body.appendChild(form);
            form.submit();
        });

        prompterText.addEventListener('touchstart', handleDragStart);
        prompterText.addEventListener('mousedown', handleDragStart);

        document.addEventListener('touchmove', handleDragMove);
        document.addEventListener('mousemove', handleDragMove);

        document.addEventListener('touchend', handleDragEnd);
        document.addEventListener('mouseup', handleDragEnd);

        setTimeout(() => {
            keyHint.style.opacity = '0';
            setTimeout(() => keyHint.style.display = 'none', 1000);
        }, 5000);
    }

    function handleDragStart(e) {
        if (isPlaying) {
            stopScrolling();
            playPauseBtn.textContent = '播放';
            playPauseBtn.classList.remove('active');
        }

        isDragging = true;
        startY = e.clientY || e.touches[0].clientY;
        startScrollPosition = scrollPosition;
        e.preventDefault();
    }

    function handleDragMove(e) {
        if (!isDragging) return;

        const currentY = e.clientY || e.touches[0].clientY;
        const deltaY = startY - currentY;
        scrollPosition = startScrollPosition + deltaY;

        scrollPosition = Math.max(0, Math.min(scrollPosition, maxScrollHeight));

        updateScrollPosition();
        updateActiveMarker();
        e.preventDefault();
    }

    function handleDragEnd() {
        isDragging = false;
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            audioElement.pause();
        } else if (isPlaying) {
            audioElement.play().catch(e => console.log('音频恢复失败'));
        }
    });

    function enableTextEdit() {
        const display = document.getElementById('prompterTextDisplay');
        const edit = document.getElementById('prompterTextEdit');

        edit.value = display.textContent || display.innerText;
        display.style.display = 'none';
        edit.style.display = 'block';
        edit.focus();
        edit.select();

        isEditing = true;
        console.log('启用文本编辑模式');
    }

    function disableTextEdit() {
        const display = document.getElementById('prompterTextDisplay');
        const edit = document.getElementById('prompterTextEdit');

        display.textContent = edit.value;

        edit.style.display = 'none';
        display.style.display = 'block';

        isEditing = false;

        calculateMaxScrollHeight();
        updateProgressBar();

        extractMarkers();

        console.log('禁用文本编辑模式（仅本地）');
    }

    function handleTextEditKeyDown(event) {
        if (event.key === 'Escape') {
            const edit = document.getElementById('prompterTextEdit');
            const display = document.getElementById('prompterTextDisplay');
            edit.style.display = 'none';
            display.style.display = 'block';
        }
        else if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
            document.getElementById('prompterTextEdit').blur();
        }
    }

    function init() {
        console.log('初始化提词器');

        let originalContent = '';

        const prompterText = document.getElementById('prompterTextDisplay');
        if (!prompterText) {
            console.error('无法找到 prompterTextDisplay 元素');
            return;
        }

        originalContent = prompterText.textContent.trim();

        calculateMaxScrollHeight();
        updateProgressBar();
        setupMediaSession();
        initAudioControl();
        setupEventListeners();

        mirrorBtn.classList.toggle('active', isMirrored);
        reverseBtn.classList.toggle('active', isReversed);
        isReversed = scrollDirection.value === 'reverse';
        scrollPosition = isReversed ? maxScrollHeight : 0;
        updateScrollPosition();

        if (isAutoFontSize) {
            calculateAutoFontSize();
        }

        extractMarkers();

        console.log('提词器初始化完成');

        if (originalContent === '等待内容更新...' || originalContent === '') {
            startContentSyncPolling();
        }
    }

    function startContentSyncPolling() {
        const pollInterval = setInterval(async () => {
            try {
                const response = await fetch('?action=fetch_latest', {
                    method: 'GET',
                    headers: { 'Accept': 'application/json' }
                });

                if (!response.ok) return;

                const data = await response.json();
                if (!data.content) return;

                const currentDisplayed = document.getElementById('prompterTextDisplay').textContent.trim();
                const isDefault = (currentDisplayed === '等待内容更新...' || currentDisplayed === '');
                const isUnchanged = (currentDisplayed === originalContent);

                if (isDefault || isUnchanged) {
                    document.getElementById('prompterTextDisplay').textContent = data.content;
                    document.getElementById('prompterTextEdit').value = data.content;
                    originalContent = data.content;

                    calculateMaxScrollHeight();
                    updateProgressBar();

                    extractMarkers();

                    if (data.chars_per_line !== undefined) {
                        charsPerLine = data.chars_per_line;
                        isAutoFontSize = charsPerLine > 0;
                        document.getElementById('charsPerLine').value = charsPerLine;

                        if (isAutoFontSize) {
                            calculateAutoFontSize();
                        }
                    }

                    console.log('内容已从服务器同步');
                }
            } catch (err) {
                console.warn('内容同步失败，稍后重试...', err);
            }
        }, 5000);

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                clearInterval(pollInterval);
            }
        });
    }

    window.addEventListener('load', init);
    window.addEventListener('resize', function() {
        calculateMaxScrollHeight();
        updateProgressBar();

        if (isAutoFontSize) {
            calculateAutoFontSize();
        }

        extractMarkers();
    });
</script>
</body>
</html>
