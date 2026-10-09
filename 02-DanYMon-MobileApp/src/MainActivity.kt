package com.ase.danymonapp

import android.os.Bundle
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat

/**
 * MainActivity — DanYMon Mobile Application
 *
 * Muestra de desarrollo móvil nativo en Android (Kotlin).
 * Implementa las mejores prácticas recomendadas por Google Android:
 * - Splash Screen API oficial nativa de Android 12+ (SplashScreen.Companion.installSplashScreen).
 * - Pantalla completa Edge-to-Edge inmersiva (enableEdgeToEdge).
 * - Gestión reactiva de WindowInsets para adaptación dinámica a barras de sistema (notch, status bar, navigation bar).
 */
class MainActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        // 1. Splash Screen oficial de Android: debe invocarse antes de super.onCreate()
        val splashScreen = installSplashScreen()

        // 2. Inicialización de ciclo de vida de la actividad
        super.onCreate(savedInstanceState)

        // 3. Activación de diseño Edge-to-Edge (pantalla completa de borde a borde)
        enableEdgeToEdge()

        // 4. Vinculación del diseño de interfaz visual
        setContentView(R.layout.activity_main)

        // 5. Ajuste reactivo de márgenes seguros para evitar solapamientos con la barra de estado y navegación
        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.main)) { view, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            view.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }
    }
}
