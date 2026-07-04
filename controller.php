<?php
session_start();
require_once 'config.php';

$db = new JsonDB();

// ============================================================
// 统一 Action 处理入口
// ============================================================
$action = $_POST['action'] ?? '';

// --- 提交新内容 ---
if ($action === 'submit') {
    handleSubmit($db);
}

// --- 设置为当前提交 ---
if ($action === 'set_current') {
    handleSetCurrent($db);
}

// --- 删除 ---
if ($action === 'delete') {
    handleDelete($db);
}

// ============================================================
// 页面数据加载（GET 请求或 POST 处理后重定向回来）
// ============================================================

// 获取最新提交的内容（is_current = true 的那条）
$latestPrompt = $db->getLatestPrompt();

// 获取所有提交的提示内容（按 ID 倒序，最新的在最前面）
$submittedPrompts = $db->getAllPrompts();

// 获取局域网内的设备
$devices = $db->getOnlineDevices();

// 初始化表单默认值（使用最新内容填充）
$formData = [
    'device_name' => '',
    'content'     => $latestPrompt['content'] ?? '',
    'font_size'   => $latestPrompt['font_size'] ?? 160,
    'speed'       => $latestPrompt['speed'] ?? 2500,
    'mirror'      => $latestPrompt['mirror'] ?? 1,
];

// ============================================================
// 函数定义
// ============================================================

function handleSubmit(JsonDB $db): void
{
    // 获取并验证表单数据
    $deviceName = trim($_POST['device_name'] ?? '');
    $content    = trim($_POST['content'] ?? '');
    $fontSize   = isset($_POST['final_font_size'])
        ? intval($_POST['final_font_size'])
        : intval($_POST['font_size'] ?? 160);
    $speed      = intval($_POST['speed'] ?? 2500);
    $mirror     = isset($_POST['mirror']) ? 1 : 0;

    // 基本验证
    if ($content === '') {
        redirectWithError('提词内容不能为空');
    }
    if ($fontSize < 10 || $fontSize > 500) {
        redirectWithError('字体大小必须在 10-500 之间');
    }
    if ($speed < 100 || $speed > 12000) {
        redirectWithError('滚动速度必须在 100-12000 之间');
    }

    // 保存到数据库
    $db->insertPrompt([
        'content'   => $content,
        'font_size' => $fontSize,
        'speed'     => $speed,
        'mirror'    => $mirror,
    ]);

    // 更新设备状态
    if ($deviceName === '') {
        $deviceName = 'Controller_' . substr(md5(uniqid()), 0, 6);
    }
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    $db->registerDevice([
        'device_name' => $deviceName,
        'device_type' => 'controller',
        'ip_address'  => $ipAddress,
    ]);

    // PRG 模式：重定向避免刷新重复提交
    redirectSuccess();
}

function handleSetCurrent(JsonDB $db): void {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $db->setCurrentPrompt($id);
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

function handleDelete(JsonDB $db): void
{
    $promptId = isset($_POST['id']) ? intval($_POST['id']) : 0;

    if ($promptId <= 0) {
        redirectWithError('无效的内容ID');
    }

    $db->deletePrompt($promptId);

    redirectSuccess();
}

function redirectSuccess(): void
{
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

function redirectWithError(string $message): void
{
    // 将错误信息存入 session
    $_SESSION['error_message'] = $message;
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>提词器主控端 by Romiy </title>
    <style>
        /* ===== CSS Variables ===== */
        :root {
            --primary: #007AFF;
            --primary-hover: #0056CC;
            --success: #34C759;
            --success-hover: #2BA84A;
            --danger: #FF3B30;
            --danger-hover: #D70015;
            --warning: #FF9500;
            --bg: #f0f2f5;
            --card-bg: #ffffff;
            --text: #1d1d1f;
            --text-secondary: #6e6e73;
            --border: #e5e5ea;
            --radius: 14px;
            --shadow: 0 2px 12px rgba(0,0,0,0.06);
            --shadow-hover: 0 4px 20px rgba(0,0,0,0.1);
        }

        /* ===== Reset ===== */
        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
            padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
        }

        /* ===== Layout ===== */
        .container {
            max-width: 860px;
            margin: 0 auto;
            padding: 24px 16px 40px;
        }

        /* ===== Header ===== */
        .page-header {
            text-align: center;
            margin-bottom: 28px;
        }
        .page-header h1 {
            font-size: 28px;
            font-weight: 700;
            color: var(--primary);
            letter-spacing: -0.5px;
        }
        .page-header p {
            font-size: 14px;
            color: var(--text-secondary);
            margin-top: 4px;
        }

        /* ===== Card ===== */
        .card {
            background: var(--card-bg);
            border-radius: var(--radius);
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: var(--shadow);
            transition: box-shadow 0.2s;
        }
        .card:hover {
            box-shadow: var(--shadow-hover);
        }
        .card-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .card-title .icon {
            font-size: 20px;
        }
        .card-subtitle {
            font-size: 12px;
            color: var(--text-secondary);
            margin-top: -8px;
            margin-bottom: 16px;
        }

        /* ===== Form ===== */
        .form-group {
            margin-bottom: 18px;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 600px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
        label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            font-size: 14px;
            color: var(--text);
        }
        label .label-hint {
            font-weight: 400;
            color: var(--text-secondary);
            font-size: 12px;
        }

        input[type="text"],
        input[type="number"],
        textarea,
        select {
            width: 100%;
            padding: 10px 14px;
            border: 1.5px solid var(--border);
            border-radius: 10px;
            font-size: 15px;
            background: #fafafa;
            color: var(--text);
            transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
            font-family: inherit;
        }
        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(0,122,255,0.12);
        }
        textarea {
            min-height: 140px;
            resize: vertical;
            line-height: 1.6;
        }

        /* ===== Checkbox ===== */
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
        }
        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            accent-color: var(--primary);
            cursor: pointer;
        }
        .checkbox-group label {
            margin: 0;
            cursor: pointer;
            font-weight: 400;
        }

        /* ===== Buttons ===== */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s, opacity 0.2s;
            font-family: inherit;
            white-space: nowrap;
        }
        .btn:active {
            transform: scale(0.97);
        }
        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .btn-primary {
            background: var(--primary);
            color: #fff;
        }
        .btn-primary:hover:not(:disabled) {
            background: var(--primary-hover);
        }
        .btn-success {
            background: var(--success);
            color: #fff;
        }
        .btn-success:hover:not(:disabled) {
            background: var(--success-hover);
        }
        .btn-danger {
            background: var(--danger);
            color: #fff;
        }
        .btn-danger:hover:not(:disabled) {
            background: var(--danger-hover);
        }
        .btn-outline {
            background: transparent;
            border: 1.5px solid var(--border);
            color: var(--text);
        }
        .btn-outline:hover:not(:disabled) {
            border-color: var(--primary);
            color: var(--primary);
        }
        .btn-block {
            width: 100%;
        }
        .btn-sm {
            padding: 6px 12px;
            font-size: 13px;
            border-radius: 8px;
        }

        /* ===== Submit Button Special ===== */
        .submit-btn {
            background: linear-gradient(135deg, var(--primary), #5856D6);
            color: #fff;
            font-size: 17px;
            font-weight: 600;
            padding: 14px 24px;
            border-radius: 12px;
            letter-spacing: 0.5px;
        }
        .submit-btn:hover:not(:disabled) {
            background: linear-gradient(135deg, var(--primary-hover), #4A49C4);
        }

        /* ===== Toast Notification ===== */
        .toast-container {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 8px;
            pointer-events: none;
        }
        .toast {
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            color: #fff;
            pointer-events: auto;
            animation: toastIn 0.35s ease, toastOut 0.35s ease 2.5s forwards;
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
            max-width: 400px;
            text-align: center;
        }
        .toast-success { background: var(--success); }
        .toast-error   { background: var(--danger); }
        .toast-info    { background: var(--primary); }
        @keyframes toastIn {
            from { opacity: 0; transform: translateY(-20px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes toastOut {
            from { opacity: 1; transform: translateY(0); }
            to   { opacity: 0; transform: translateY(-20px); }
        }

        /* ===== Prompt List ===== */
        .prompt-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .prompt-item {
            background: #f8f9fb;
            border: 1.5px solid var(--border);
            border-radius: 12px;
            padding: 16px;
            transition: border-color 0.2s, box-shadow 0.2s, transform 0.15s;
        }
        .prompt-item.is-current {
            border-color: var(--primary);
            background: linear-gradient(135deg, #f0f7ff, #e8f4ff);
            box-shadow: 0 2px 12px rgba(0,122,255,0.1);
        }
        .prompt-item.is-current .prompt-badge {
            display: inline-block;
        }

        .prompt-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
        }
        .prompt-title {
            font-weight: 600;
            font-size: 15px;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
            min-width: 0;
        }
        .prompt-title-text {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .prompt-badge {
            display: none;
            background: var(--primary);
            color: #fff;
            font-size: 10px;
            padding: 2px 8px;
            border-radius: 10px;
            font-weight: 600;
            letter-spacing: 0.5px;
            flex-shrink: 0;
        }

        .prompt-actions {
            display: flex;
            gap: 6px;
            flex-shrink: 0;
        }

        .prompt-content {
            margin: 10px 0 8px;
            padding: 10px 14px;
            background: #fff;
            border-radius: 8px;
            border-left: 3px solid var(--primary);
            font-size: 13px;
            line-height: 1.6;
            color: #444;
            max-height: 80px;
            overflow: hidden;
            word-break: break-word;
            transition: max-height 0.3s ease;
        }
        .prompt-content.expanded {
            max-height: 600px;
        }

        .prompt-stats {
            display: flex;
            gap: 16px;
            font-size: 12px;
            color: var(--text-secondary);
            flex-wrap: wrap;
        }
        .prompt-stats span {
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }
        .stat-font   { color: var(--primary); }
        .stat-speed  { color: var(--success); }
        .stat-mirror { color: var(--warning); }

        .expand-btn {
            background: none;
            border: none;
            color: var(--primary);
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            padding: 2px 0;
            font-family: inherit;
        }
        .expand-btn:hover {
            text-decoration: underline;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-secondary);
        }
        .empty-state .empty-icon {
            font-size: 48px;
            margin-bottom: 12px;
            opacity: 0.4;
        }
        .empty-state p {
            font-size: 14px;
        }

        /* ===== Device List ===== */
        .device-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .device-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 14px;
            background: #f8f9fb;
            border-radius: 10px;
            transition: background 0.2s;
        }
        .device-item:hover {
            background: #f0f1f4;
        }
        .device-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--success);
            flex-shrink: 0;
        }
        .device-type-badge {
            font-size: 11px;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-controller {
            background: rgba(0,122,255,0.1);
            color: var(--primary);
        }
        .badge-viewer {
            background: rgba(52,199,89,0.1);
            color: var(--success);
        }
        .device-name {
            font-weight: 500;
            font-size: 14px;
        }
        .device-ip {
            font-size: 13px;
            color: var(--text-secondary);
            font-family: "SF Mono", Monaco, monospace;
        }
        .device-meta {
            font-size: 12px;
            color: var(--text-secondary);
        }

        /* ===== Loading Spinner ===== */
        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* ===== Footer ===== */
        .page-footer {
            text-align: center;
            padding: 20px;
            font-size: 12px;
            color: var(--text-secondary);
        }

        /* ===== Responsive ===== */
        @media (max-width: 600px) {
            .container {
                padding: 16px 10px 30px;
            }
            .card {
                padding: 18px 14px;
            }
            .page-header h1 {
                font-size: 22px;
            }
            .prompt-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .prompt-actions {
                align-self: flex-end;
            }
            .prompt-stats {
                gap: 10px;
            }
            .device-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
        }
    </style>
</head>
<body>

<?php
// 显示 session 中的错误消息
if (!empty($_SESSION['error_message'])) {
    $errorMsg = htmlspecialchars($_SESSION['error_message']);
    unset($_SESSION['error_message']);
    echo <<<HTML
    <div class="toast-container" id="toastContainer">
        <div class="toast toast-error">⚠️ {$errorMsg}</div>
    </div>
HTML;
}
?>

<div class="container">
    <!-- Page Header -->
    <div class="page-header">
        <h1>提词器主控端</h1>
        <p>创建和管理提词内容，实时推送到被控设备</p>
    </div>

    <!-- ===== 提交表单 ===== -->
    <div class="card">
        <div class="card-title">
            <span class="icon">📝</span> 提交提词内容
        </div>

        <form method="post" id="mainForm">
            <input type="hidden" name="action" value="submit">

            <div class="form-group">
                <label for="device_name">
                    设备名称
                    <span class="label-hint">（可选，留空自动生成）</span>
                </label>
                <input type="text" id="device_name" name="device_name"
                       placeholder="比如日期 或者设备 "
                       value="<?php echo htmlspecialchars($formData['device_name']); ?>">
            </div>

            <div class="form-group">
                <label for="content">
                    提词内容 <span style="color:var(--danger)">*</span>
                </label>
                <textarea id="content" name="content"
                          placeholder="在此输入提词内容..." required><?php echo htmlspecialchars($formData['content']); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="font_size">字体大小</label>
                    <select id="font_size" name="font_size" onchange="toggleCustomFontSize()">
                        <option value="18"  <?php echo $formData['font_size'] == 18  ? 'selected' : ''; ?>>小 (18px)</option>
                        <option value="24"  <?php echo $formData['font_size'] == 24  ? 'selected' : ''; ?>>中 (24px)</option>
                        <option value="30"  <?php echo $formData['font_size'] == 30  ? 'selected' : ''; ?>>大 (30px)</option>
                        <option value="36"  <?php echo $formData['font_size'] == 36  ? 'selected' : ''; ?>>特大 (36px)</option>
                        <option value="custom" <?php echo !in_array($formData['font_size'], [18,24,30,36]) ? 'selected' : ''; ?>>自定义</option>
                    </select>
                    <div id="custom_font_size_container" style="margin-top: 8px; display: <?php echo !in_array($formData['font_size'], [18,24,30,36]) ? 'block' : 'none'; ?>;">
                        <input type="number" id="custom_font_size" name="custom_font_size"
                               min="10" max="500" placeholder="输入自定义字号（10-500）"
                               value="<?php echo !in_array($formData['font_size'], [18,24,30,36]) ? $formData['font_size'] : ''; ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="speed">
                        滚动速度
                        <span class="label-hint">（100-12000，值越大越慢）</span>
                    </label>
                    <input type="number" id="speed" name="speed"
                           min="100" max="12000" step="100"
                           value="<?php echo $formData['speed']; ?>" required>
                </div>
            </div>

            <div class="form-group">
                <div class="checkbox-group">
                    <input type="checkbox" id="mirror" name="mirror" value="1"
                           <?php echo $formData['mirror'] ? 'checked' : ''; ?>>
                    <label for="mirror">镜像显示（提词器反射使用）</label>
                </div>
            </div>

            <button type="submit" class="btn submit-btn btn-block" id="submitBtn">
                提交内容
            </button>
        </form>
    </div>

    <!-- ===== 已提交内容列表 ===== -->
    <div class="card">
        <div class="card-title">
            <span class="icon">📋</span> 已提交内容
        </div>
        <div class="card-subtitle">
            点击"提交"按钮将内容推送到被控端 · 新提交的内容自动设为当前
        </div>

        <div class="prompt-list" id="promptList">
            <?php if (empty($submittedPrompts)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <p>暂无提交的内容</p>
                    <p style="margin-top:4px; font-size:12px;">提交第一条提词内容后，它将出现在这里</p>
                </div>
            <?php else: ?>
                <?php foreach($submittedPrompts as $index => $prompt):
                    $isCurrent   = !empty($prompt['is_current']);
                    $contentPreview = htmlspecialchars(mb_substr($prompt['content'], 0, 50));
                    if (mb_strlen($prompt['content']) > 50) {
                        $contentPreview .= '...';
                    }
                    $fullContent = nl2br(htmlspecialchars($prompt['content']));
                    $createdTime = new DateTime($prompt['created_at'] ?? date('Y-m-d H:i:s'));
                    $formattedTime = $createdTime->format('m-d H:i');
                    $needsExpand = (mb_strlen($prompt['content']) > 120);
                ?>
                    <div class="prompt-item <?php echo $isCurrent ? 'is-current' : ''; ?>"
                         data-id="<?php echo $prompt['id']; ?>">

                        <div class="prompt-header">
                            <div class="prompt-title">
                                <span class="prompt-title-text"><?php echo $contentPreview; ?></span>
                                <?php if ($isCurrent): ?>
                                    <span class="prompt-badge">★ 当前使用</span>
                                <?php endif; ?>
                            </div>
                            <div class="prompt-actions">
                                <?php if (!$isCurrent): ?>
                                    <button class="btn btn-primary btn-sm submit-to-display-btn"
                                            data-id="<?php echo $prompt['id']; ?>"
                                            title="提交到被控端">
                                        提交
                                    </button>
                                <?php endif; ?>
                                <button class="btn btn-danger btn-sm delete-btn"
                                        data-id="<?php echo $prompt['id']; ?>"
                                        title="删除">
                                        删除
                                </button>
                            </div>
                        </div>

                        <div class="prompt-content <?php echo $needsExpand ? '' : 'expanded'; ?>">
                            <?php echo $fullContent; ?>
                        </div>

                        <?php if ($needsExpand): ?>
                            <button class="expand-btn">展开全部 ▾</button>
                        <?php endif; ?>

                        <div class="prompt-stats">
                            <span class="stat-font">🔤 <?php echo $prompt['font_size']; ?>px</span>
                            <span class="stat-speed">⚡ <?php echo $prompt['speed']; ?></span>
                            <span class="stat-mirror"><?php echo $prompt['mirror'] ? '🔄 镜像' : '📄 正常'; ?></span>
                            <span>🕐 <?php echo $formattedTime; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== 局域网设备 ===== -->
    <div class="card">
        <div class="card-title">
            <span class="icon">📡</span> 局域网设备
        </div>
        <div class="card-subtitle">
            最近 5 分钟内有活动的设备
        </div>

        <div class="device-list">
            <?php if (empty($devices)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📡</div>
                    <p>暂无在线设备</p>
                    <p style="margin-top:4px; font-size:12px;">被控端设备上线后将自动显示</p>
                </div>
            <?php else: ?>
                <?php foreach($devices as $device): ?>
                    <div class="device-item">
                        <div class="device-info">
                            <span class="status-dot"></span>
                            <span class="device-type-badge <?php echo $device['device_type'] == 'controller' ? 'badge-controller' : 'badge-viewer'; ?>">
                                <?php echo $device['device_type'] == 'controller' ? '主控' : '被控'; ?>
                            </span>
                            <span class="device-name"><?php echo htmlspecialchars($device['device_name']); ?></span>
                        </div>
                        <div>
                            <span class="device-ip"><?php echo htmlspecialchars($device['ip_address']); ?></span>
                            <span class="device-meta">· <?php echo $createdTime = (new DateTime($device['last_seen']))->format('H:i'); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="page-footer">
        提词器主控系统 · Power By Romiy 2025 
    </div>
</div>

<script>
// ===== Toast Notification =====
function showToast(message, type = 'info') {
    const container = document.createElement('div');
    container.className = 'toast-container';
    container.innerHTML = `<div class="toast toast-${type}">${message}</div>`;
    document.body.appendChild(container);
    setTimeout(() => container.remove(), 3000);
}

// ===== 自定义字号切换 =====
function toggleCustomFontSize() {
    const sel = document.getElementById('font_size');
    const box = document.getElementById('custom_font_size_container');
    const inp = document.getElementById('custom_font_size');
    if (sel.value === 'custom') {
        box.style.display = 'block';
        inp.setAttribute('required', 'required');
    } else {
        box.style.display = 'none';
        inp.removeAttribute('required');
    }
}

// ===== 表单提交前处理 =====
document.getElementById('mainForm').addEventListener('submit', function(e) {
    const sel = document.getElementById('font_size');
    const inp = document.getElementById('custom_font_size');
    if (sel.value === 'custom') {
        if (!inp.value || inp.value < 10 || inp.value > 500) {
            e.preventDefault();
            showToast('请输入有效的自定义字号（10-500）', 'error');
            return;
        }
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'final_font_size';
        hidden.value = inp.value;
        this.appendChild(hidden);
    }
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> 提交中...';
});

// ===== 展开/收起内容 =====
function toggleContent(btn) {
    const box = btn.previousElementSibling;
    const isOpen = box.classList.toggle('expanded');
    btn.textContent = isOpen ? '收起 ▴' : '展开全部 ▾';
}

// ===== AJAX 操作（提交 / 删除） =====
async function doAction(action, id, confirmMsg) {
    if (!confirm(confirmMsg)) return;

    const btn = event.target.closest('button');
    const origHTML = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span>';

    try {
        const resp = await fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=${encodeURIComponent(action)}&id=${encodeURIComponent(id)}`
        });
        if (!resp.ok) throw new Error('网络请求失败');
        showToast(action === 'delete' ? '已删除' : '已提交到被控端', 'success');
        setTimeout(() => location.reload(), 600);
    } catch (err) {
        showToast('操作失败：' + err.message, 'error');
        btn.disabled = false;
        btn.innerHTML = origHTML;
    }
}

// ===== 事件委托 =====
document.addEventListener('click', function(e) {
    // 展开/收起按钮
    const expandBtn = e.target.closest('.expand-btn');
    if (expandBtn) {
        toggleContent(expandBtn);
        return;
    }
    // 提交到被控端按钮
    const submitBtn = e.target.closest('.submit-to-display-btn');
    if (submitBtn) {
        doAction('set_current', submitBtn.dataset.id, '确定要将此内容提交到被控端吗？');
        return;
    }
    // 删除按钮
    const delBtn = e.target.closest('.delete-btn');
    if (delBtn) {
        doAction('delete', delBtn.dataset.id, '确定要删除此内容吗？此操作不可恢复。');
        return;
    }
});

// ===== 键盘快捷键 =====
document.addEventListener('keydown', function(e) {
    // Ctrl+Enter 提交表单
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
        e.preventDefault();
        document.getElementById('mainForm').requestSubmit();
    }
});
</script>

</body>
</html>
