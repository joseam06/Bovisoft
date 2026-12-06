<div id="landing-surface">
<main id="landing-page">
    <section id="inicio" class="lp-hero">
        <div class="lp-wrap">
            <div class="lp-hero-grid">
                <div>
                    <h1>Tu finca bajo control, <em>incluso sin Internet.</em></h1>
                    <p class="lp-lead">BoviSoft reúne tus animales, potreros, producción, salud y finanzas. La información que necesitas para gestionar tu ganadería, desde tu navegador.</p>
                    <div class="lp-actions">
                        <button type="button" data-open="register" class="lp-button">Comenzar ahora <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                        <a href="#caracteristicas" class="lp-link">Conocer BoviSoft <i class="fas fa-arrow-down" aria-hidden="true"></i></a>
                        <x-pwa-install context="landing" />
                    </div>
                </div>
                <figure class="lp-screen lp-livestock">
                    <img src="{{ asset('images/ganaderia.jpg') }}" width="5472" height="3648" alt="Ganado en el campo" fetchpriority="high" decoding="async">
                </figure>
            </div>
            <ul class="lp-promises" aria-label="Beneficios de BoviSoft">
                <li><i class="fas fa-globe" aria-hidden="true"></i>Sin instalación obligatoria</li>
                <li><i class="fas fa-cloud" aria-hidden="true"></i>Trabajo sin conexión</li>
                <li><i class="fas fa-sync-alt" aria-hidden="true"></i>Sincronización automática</li>
            </ul>
        </div>
    </section>

    <section id="beneficios" class="lp-section lp-benefits">
        <div class="lp-wrap">
            <div class="lp-intro">
                <h2>Menos registros dispersos.<br>Más claridad para tu finca.</h2>
                <p class="lp-lead">Una herramienta para acompañar el trabajo diario de ganaderos y pequeños productores rurales, también donde la señal no siempre llega.</p>
            </div>
            <div class="lp-benefit-list">
                <article><i class="fas fa-folder-open" aria-hidden="true"></i><h3>Cada animal tiene su historia</h3><p>Consulta sus datos, producción y eventos sanitarios sin buscar en registros separados.</p></article>
                <article><i class="fas fa-chart-line" aria-hidden="true"></i><h3>Decide con tus propios datos</h3><p>Revisa inventarios, ingresos, egresos y reportes para entender cómo marcha tu actividad ganadera.</p></article>
                <article><i class="fas fa-mobile-alt" aria-hidden="true"></i><h3>Del escritorio al potrero</h3><p>Accede desde celular, tablet o computador. Continúa con los datos disponibles en tu navegador cuando pierdas la conexión.</p></article>
            </div>
        </div>
    </section>

    <section id="caracteristicas" class="lp-section">
        <div class="lp-wrap">
            <div class="lp-intro"><h2>Tu gestión ganadera, conectada.</h2><p class="lp-lead">Desde el registro de una finca hasta el historial de un animal: las herramientas de tu día a día comparten la misma información.</p></div>
            <figure class="lp-screen lp-product-preview">
                <img src="{{ asset('images/caracteristicas.png') }}" width="1366" height="678" alt="Panel de BoviSoft con inventario de animales, fincas, alertas y producción" loading="lazy" decoding="async">
                <figcaption>Vista del panel de control de BoviSoft. La información de tu finca, en un solo lugar.</figcaption>
            </figure>
            <div class="lp-modules">
                <article class="lp-module"><i class="fas fa-map-marked-alt" aria-hidden="true"></i><div><h3>Fincas y potreros</h3><p>Organiza tus fincas, la asignación de animales y la ocupación de tus potreros.</p></div></article>
                <article class="lp-module"><i class="fas fa-paw" aria-hidden="true"></i><div><h3>Inventario de animales</h3><p>Registra y consulta las fichas de tu ganado, sus características y su historial.</p></div></article>
                <article class="lp-module"><i class="fas fa-heartbeat" aria-hidden="true"></i><div><h3>Salud y seguimiento</h3><p>Lleva el control de vacunas, tratamientos, carencias y próximas aplicaciones.</p></div></article>
                <article class="lp-module"><i class="fas fa-tint" aria-hidden="true"></i><div><h3>Producción</h3><p>Registra la producción de leche y consulta su evolución por animal y finca.</p></div></article>
                <article class="lp-module"><i class="fas fa-wallet" aria-hidden="true"></i><div><h3>Ingresos y egresos</h3><p>Organiza los movimientos financieros relacionados con tu operación ganadera.</p></div></article>
                <article class="lp-module"><i class="fas fa-chart-bar" aria-hidden="true"></i><div><h3>Alertas y reportes</h3><p>Consulta recordatorios, estadísticas y reportes para hacer seguimiento a tu finca.</p></div></article>
            </div>
        </div>
    </section>

    <section id="sin-conexion" class="lp-section lp-offline">
        <div class="lp-wrap lp-offline-grid">
            <div class="lp-offline-intro"><i class="fas fa-cloud" aria-hidden="true"></i><h2>La señal puede faltar.<br>Tu trabajo continúa.</h2><p class="lp-lead">El modo sin conexión está integrado en las pantallas habituales de BoviSoft. Sin abrir otra aplicación ni activar un modo especial.</p></div>
            <div>
                <ol class="lp-steps">
                    <li><h3>Entra con Internet</h3><p>Inicia sesión y permite que BoviSoft guarde automáticamente la interfaz y los datos autorizados en ese navegador.</p></li>
                    <li><h3>Continúa en el campo</h3><p>Si pierdes la señal, consulta los datos guardados y registra cambios en las funciones disponibles sin conexión.</p></li>
                    <li><h3>Reconecta y sincroniza</h3><p>Con BoviSoft abierto y tu cuenta activa, los cambios se sincronizan automáticamente. Si requieren atención, la aplicación te avisa.</p></li>
                </ol>
                <p class="lp-note">La primera entrada requiere Internet. Usa el mismo navegador donde se guardaron tus datos. Mapas externos, verificación de correo y operaciones sensibles de cuenta necesitan conexión.</p>
            </div>
        </div>
    </section>

    <section id="preguntas" class="lp-section">
        <div class="lp-wrap lp-faq">
            <h2>Antes de empezar</h2>
            <details><summary>¿Tengo que instalar una aplicación?</summary><p>No. BoviSoft es una página web que utilizas desde el navegador de tu celular, tablet o computador. No necesitas instalar una aplicación para comenzar.</p></details>
            <details><summary>¿Puedo entrar por primera vez sin Internet?</summary><p>Necesitas conexión para iniciar sesión y guardar los datos inicialmente. Después puedes trabajar sin Internet con la información disponible en ese mismo navegador.</p></details>
            <details><summary>¿Qué pasa con los cambios que hago sin conexión?</summary><p>Se guardan en ese dispositivo. Al recuperar Internet, con BoviSoft abierto y tu cuenta activa, se envían al servidor. Los errores o conflictos se muestran para que puedas revisarlos.</p></details>
            <details><summary>¿Mis datos aparecen en otro dispositivo?</summary><p>Los cambios confirmados por el servidor pueden recibirse en tus otros dispositivos al conectarlos con tu cuenta. Los pendientes guardados solo en un dispositivo necesitan sincronizarse antes de estar disponibles en los demás.</p></details>
            <details><summary>¿Cómo recupero el acceso a mi cuenta?</summary><p>Usa la opción de recuperación en el inicio de sesión. Mantén un correo verificado y tus métodos de acceso actualizados desde Mi perfil; estos procesos necesitan Internet.</p></details>
        </div>
    </section>

    <section id="contacto" class="lp-section lp-contact">
        <div class="lp-wrap">
            <div class="lp-contact-grid">
                <div>
                    <h2>Hablemos de tu finca.</h2>
                    <p class="lp-lead">¿Tienes dudas sobre BoviSoft o quieres conocer mejor sus herramientas? Cuéntanos qué necesitas para tu gestión ganadera.</p>
                    <div class="lp-actions"><a href="mailto:contacto@bovisoft.site" class="lp-button">Escribir al equipo <i class="fas fa-arrow-right" aria-hidden="true"></i></a><button type="button" class="lp-link" data-open="register">Comenzar ahora</button></div>
                </div>
                <address class="lp-contact-methods">
                    <a href="mailto:contacto@bovisoft.site" class="lp-contact-method"><i class="fas fa-envelope" aria-hidden="true"></i><span><span class="lp-contact-label">Correo electrónico</span><span class="lp-contact-value">contacto@bovisoft.site</span></span><i class="fas fa-arrow-up" aria-hidden="true"></i></a>
                    <a href="tel:+573217617349" class="lp-contact-method"><i class="fas fa-phone-alt" aria-hidden="true"></i><span><span class="lp-contact-label">Teléfono</span><span class="lp-contact-value">+57 321 761 7349</span></span><i class="fas fa-arrow-up" aria-hidden="true"></i></a>
                    <div class="lp-contact-method lp-contact-location"><i class="fas fa-map-marker-alt" aria-hidden="true"></i><span><span class="lp-contact-label">Desde Colombia</span><span class="lp-contact-value">Montería, Colombia</span></span></div>
                </address>
            </div>
        </div>
    </section>
</main>
<footer id="landing-footer">
    <div class="lp-wrap">
        <div class="lp-footer-top">
            <div class="lp-footer-brand">
                <a href="#inicio" class="lp-footer-logo" aria-label="BoviSoft, volver al inicio"><img src="{{ asset('images/logowhite.png') }}" width="44" height="44" alt=""><span>BoviSoft</span></a>
                <p>Software de gestión ganadera<br>para pequeños productores rurales.</p>
            </div>
        </div>
        <div class="lp-footer-bottom"><p>© {{ date('Y') }} BoviSoft. Todos los derechos reservados.</p></div>
    </div>
</footer>
</div>
