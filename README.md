# I.E. Victor Armando Pineda Tagle — Sistema de Gestión Escolar

## Estructura del proyecto
```
├── login.html          → Pantalla de acceso
├── index.html          → Panel principal + buscador + verificador seguro
├── consulta_sis.php    → Backend PHP que consulta el portal SIS real
├── logo.png            → Logo institucional
├── Dockerfile          → Configuración del servidor PHP para Render
├── render.yaml         → Configuración de despliegue en Render.com
└── .htaccess           → Reglas del servidor Apache
```

## Despliegue en Render.com
1. Subir esta carpeta a GitHub (repositorio público o privado)
2. Ir a render.com → New → Web Service
3. Conectar el repositorio de GitHub
4. Render detecta el Dockerfile automáticamente
5. Clic en Deploy → esperar 2-3 minutos
6. Abrir la URL generada

## Usuarios de acceso
- director.pineda / director2026
- secretaria.ie / secretaria2026
- docente.aula / docente2026
