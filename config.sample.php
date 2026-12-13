<?php
/**
 * ============================================================
 *  网盘短链助手 · 资源短链系统 —— 全局配置
 * ============================================================
 *  部署后请务必修改 db 段与 admin 段的账号密码。
 */

return [

    /* ---------------- 数据库 ---------------- */
    'db' => [
        // mysql：线上正式环境；sqlite：本地零配置调试
        // 也可用环境变量 HL_DB_DRIVER=sqlite 临时切换，无需改文件
        'driver'   => getenv('HL_DB_DRIVER') ?: 'mysql',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'holdlinks',
        'username' => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
        'sqlite'   => __DIR__ . '/data/app.db',
    ],

    /* ---------------- 站点信息（可在后台覆盖） ---------------- */
    'site' => [
        'name'         => '网盘短链助手',
        'short_domain' => '',   // 短链域名，如 https://s.example.com，留空则自动识别
        'icp'          => '',   // 填你自己的备案号，留空则不显示
        'home_url'     => '/',   // 页脚「首页」链接，留空/斜杠表示本站首页
        'search_url'   => '/search',
        'terms_url'    => '/terms',
        'privacy_url'  => '/privacy',
        'complaint_url' => '/complaint',
    ],

    /* ---------------- 首次安装时创建的管理员 ---------------- */
    'admin' => [
        'username' => 'admin',
        'password' => 'admin888',
    ],

    /* ---------------- 网盘主题 ---------------- */
    'theme' => [
        'quark' => [
            'class'  => 'quark-page',
            'label'  => '夸克网盘',
            'app'    => '夸克APP',
            'accent' => '#0d53ff',
            'bg'     => 'rgb(242, 246, 254)',
            'logo'   => 'quark-logo.png',
            'logoclass' => 'quark-logo-image',
            'tips_after' => ' - 点击搜索框相机 - 扫码',
            'client' => 'https://pan.quark.cn/',
            'qrcode' => 'quark-download-qr.png',
        ],
        'baidu' => [
            'class'  => 'baidu-page',
            'label'  => '百度网盘',
            'app'    => '百度网盘APP',
            'accent' => '#2f7df6',
            'bg'     => 'rgb(220, 239, 254)',
            'logo'   => 'baidu-logo.png',
            'logoclass' => 'baidu-logo-image',
            'tips_after' => ' - 点击搜索框相机 - 扫码',
            'client' => 'https://pan.baidu.com/',
            'qrcode' => 'baidu-download/qrcode.png',
        ],
        'xunlei' => [
            'class'  => 'xunlei-page',
            'label'  => '迅雷云盘',
            'app'    => '迅雷APP',
            'accent' => '#3f85ff',
            'bg'     => 'rgb(246, 246, 247)',
            'logo'   => 'xunlei-logo.svg',
            'logoclass' => 'xunlei-logo-image',
            'tips_after' => ' - 扫码访问资源',
            'client' => 'https://pan.xunlei.com/',
            'qrcode' => 'xunlei-download/qrcode.png',
        ],
    ],

    /* ---------------- 其它 ---------------- */
    'debug' => false,
];
