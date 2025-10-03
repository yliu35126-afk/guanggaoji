plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
}

// 构建完成后复制并重命名 APK，追加时间戳避免文件名重复（Windows 友好）

android {
    namespace = "com.example.myapplication"
    compileSdk = 36

    defaultConfig {
        applicationId = "com.example.myapplication"
        minSdk = 24
        targetSdk = 36
        versionCode = 2
        versionName = "1.1"

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    signingConfigs {
        create("release") {
            // 使用调试签名配置，方便安装测试
            storeFile = file("${System.getProperty("user.home")}/.android/debug.keystore")
            storePassword = "android"
            keyAlias = "androiddebugkey"
            keyPassword = "android"
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
            signingConfig = signingConfigs.getByName("release")
            buildConfigField("String", "BACKEND_BASE_URL", "\"https://yiqilishi.com.cn/\"")
            buildConfigField("String", "SOCKET_BASE_URL", "\"https://yiqilishi.com.cn\"")
            buildConfigField("String", "SOCKET_PATH", "\"/im/socket.io/\"")
            buildConfigField("int", "LOTTERY_DURATION_MS", "12000")
        }
        // 可安装的测试版本：使用调试签名，避免签名冲突并便于联调安装
        create("installable") {
            initWith(getByName("release"))
            isMinifyEnabled = false
            signingConfig = signingConfigs.getByName("release")
            // 避免和正式包签名/包名冲突（如设备上残留旧包）
            applicationIdSuffix = ".dev"
            versionNameSuffix = "-dev"
            matchingFallbacks += listOf("release")
            buildConfigField("String", "BACKEND_BASE_URL", "\"https://yiqilishi.com.cn/\"")
            buildConfigField("String", "SOCKET_BASE_URL", "\"https://yiqilishi.com.cn\"")
            buildConfigField("String", "SOCKET_PATH", "\"/im/socket.io/\"")
            buildConfigField("int", "LOTTERY_DURATION_MS", "12000")
        }
    }
    // 启用 BuildConfig 以支持自定义构建常量（如 LOTTERY_DURATION_MS 等）
    buildFeatures {
        buildConfig = true
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
    }
    kotlinOptions {
        jvmTarget = "11"
    }
}

// 为 installable 与 release 构建添加收尾任务：复制到 app/app/ 目录并重命名
val timestamp: String = System.currentTimeMillis().toString()

tasks.register<Copy>("renameInstallableApk") {
    val src = layout.buildDirectory.file("outputs/apk/installable/app-installable.apk")
    from(src)
    into(file("${project.projectDir}/app"))
    rename { "yiqilishi-installable-${timestamp}.apk" }
}

tasks.register<Copy>("renameReleaseApk") {
    val src = layout.buildDirectory.file("outputs/apk/release/app-release.apk")
    from(src)
    into(file("${project.projectDir}/app"))
    rename { "yiqilishi-release-${timestamp}.apk" }
}

// 某些AGP版本不会生成 assembleInstallable 任务，这里不强行绑定，避免构建失败

// 避免在配置期直接查找任务导致构建失败，改为遍历匹配
tasks.configureEach {
    if (name == "assembleRelease") {
        finalizedBy("renameReleaseApk")
    }
    if (name == "assembleInstallable") {
        finalizedBy("renameInstallableApk")
    }
}

dependencies {

    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.appcompat)
    implementation(libs.material)
    implementation("androidx.gridlayout:gridlayout:1.0.0")
    implementation("androidx.cardview:cardview:1.0.0")
    implementation("androidx.recyclerview:recyclerview:1.3.2")
    
    // 网络请求相关依赖
    implementation("com.squareup.retrofit2:retrofit:2.9.0")
    implementation("com.squareup.retrofit2:converter-gson:2.9.0")
    implementation("com.squareup.okhttp3:okhttp:4.11.0")
    implementation("com.squareup.okhttp3:logging-interceptor:4.11.0")
    implementation("com.google.code.gson:gson:2.10.1")
    
    // WebSocket相关依赖
    implementation("io.socket:socket.io-client:2.1.0")
    
    // 图片加载库
    implementation("com.github.bumptech.glide:glide:4.15.1")
    
    // 二维码生成库
    implementation("com.google.zxing:core:3.5.2")
    implementation("com.journeyapps:zxing-android-embedded:4.3.0")
    
    testImplementation(libs.junit)
    androidTestImplementation(libs.androidx.junit)
    androidTestImplementation(libs.androidx.espresso.core)
}