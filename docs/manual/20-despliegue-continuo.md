# Despliegue continuo (CD) en Ubuntu Server

Con despliegue continuo, el servidor se actualiza solo cada vez que se publica una nueva versión
de GestConv+, sin intervención manual. Este capítulo asume una instalación en Ubuntu Server como la
descrita en
[Instalación y puesta en marcha](01-instalacion-y-puesta-en-marcha.md#despliegue-en-ubuntu-server-2604)
(automatizada con `install-ubuntu.sh` o [paso a paso](19-ubuntu-instalacion-manual.md)).

La base es siempre el mismo script de actualización; la diferencia está en cómo se activa:
**sondeo periódico** (más sencillo, sin puertos extra) o **webhook** (instantáneo, requiere un
puerto adicional).

## Script de actualización compartido

El script `dist/update-ubuntu.sh` del repositorio hace exactamente esto: compara la versión
instalada (fichero `.version`) con la última publicada en GitHub Releases y, si difieren, para los
servicios, descarga y extrae el paquete nuevo, y los vuelve a arrancar. Si ya está en la última
versión no hace nada y termina en `0`, así que es seguro invocarlo repetidamente desde un timer o
un webhook.

!!! info "Comprobación de integridad"
    Cada versión publica un fichero `SHA256SUMS` con las sumas de sus paquetes y del propio
    script de actualización. El script no instala nada sin comprobar el paquete contra ese
    fichero: si falta o no coincide, se detiene **antes de parar los servicios**, sin tocar la
    instalación. Además, al arrancar se renueva a sí mismo con el script publicado en la última
    versión (también comprobado), para que una copia antigua no se quede sin las correcciones
    posteriores. Las sumas detectan una descarga corrupta o alterada por el camino; no protegen
    frente a quien pueda publicar una versión.

Descárgalo a la instalación:

```bash
sudo curl -fsSL https://raw.githubusercontent.com/reasol-edu/gestconv-plus/main/dist/update-ubuntu.sh \
  -o /opt/gestconv-plus/gestconv-update.sh
sudo chmod +x /opt/gestconv-plus/gestconv-update.sh
```

Para una actualización puntual, sin automatizar nada, basta con ejecutarlo directamente:

```bash
sudo bash /opt/gestconv-plus/gestconv-update.sh
```

Admite `--force` para reinstalar aunque la versión publicada parezca igual a la instalada (por
ejemplo, tras una re-release que mueve la misma etiqueta a otro commit):

```bash
sudo bash /opt/gestconv-plus/gestconv-update.sh --force
```

## Opción A — Sondeo periódico con systemd timer

El timer comprueba si hay nueva versión cada 15 minutos. No requiere abrir ningún puerto extra ni
configurar el repositorio remoto.

El script `dist/setup-update-timer.sh` del repositorio hace todo esto: descarga
`gestconv-update.sh`, crea el servicio y el timer de systemd, y activa el timer. Es idempotente
(puede volver a ejecutarse sin duplicar nada, p. ej. para refrescar `gestconv-update.sh` a su
última versión):

```bash
curl -fsSL https://raw.githubusercontent.com/reasol-edu/gestconv-plus/main/dist/setup-update-timer.sh \
  | sudo bash
```

Verifica que el timer está activo:

```bash
systemctl list-timers gestconv-update.timer
```

Para forzar una comprobación inmediata sin esperar al siguiente disparo:

```bash
sudo systemctl start gestconv-update.service
journalctl -u gestconv-update.service -n 20
```

## Opción B — Webhook desde GitHub

El webhook recibe la señal de GitHub en el momento exacto en que se publica la release, sin ningún
retardo de sondeo. Requiere abrir el puerto elegido en el cortafuegos y configurar un secreto
compartido en GitHub.

**1. Instala `webhook`:**

```bash
sudo apt-get install -y webhook
```

**2. Crea la configuración del receptor:**

```bash
sudo -u gestconvplus tee /opt/gestconv-plus/webhook.json > /dev/null << 'EOF'
[
  {
    "id": "gestconv-update",
    "execute-command": "/usr/bin/sudo",
    "pass-arguments-to-command": [
      { "source": "string", "name": "/opt/gestconv-plus/gestconv-update.sh" }
    ],
    "command-working-directory": "/opt/gestconv-plus",
    "response-message": "Actualización iniciada",
    "trigger-rule": {
      "and": [
        {
          "match": {
            "type": "payload-hmac-sha256",
            "secret": "WEBHOOK_SECRET",
            "parameter": { "source": "header", "name": "X-Hub-Signature-256" }
          }
        },
        {
          "match": {
            "type": "value",
            "value": "release",
            "parameter": { "source": "payload", "name": "action" }
          }
        }
      ]
    }
  }
]
EOF
```

Sustituye `WEBHOOK_SECRET` por una cadena aleatoria larga (p. ej. `openssl rand -hex 32`).

**3. Crea el servicio systemd para el receptor:**

El propio proceso `webhook` se ejecuta sin privilegios, como `gestconvplus`; solo el script de
actualización necesita root, así que se le concede permiso justo para ese único comando:

```bash
sudo tee /etc/sudoers.d/gestconv-update > /dev/null << 'EOF'
gestconvplus ALL=(root) NOPASSWD: /opt/gestconv-plus/gestconv-update.sh
EOF
sudo chmod 440 /etc/sudoers.d/gestconv-update

sudo tee /etc/systemd/system/gestconv-webhook.service > /dev/null << 'UNIT'
[Unit]
Description=GestConv+ — receptor de webhooks
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=gestconvplus
ExecStart=/usr/bin/webhook -hooks /opt/gestconv-plus/webhook.json -port 9000 -verbose
Restart=on-failure
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT

sudo systemctl daemon-reload
sudo systemctl enable --now gestconv-webhook
```

**4. Abre el puerto en el cortafuegos:**

```bash
sudo ufw allow 9000/tcp comment 'GestConv+ webhook'
```

**5. Configura el webhook en GitHub:**

En el repositorio ve a **Settings → Webhooks → Add webhook**:

| Campo | Valor |
|-------|-------|
| Payload URL | `https://tudominio.es:9000/hooks/gestconv-update` |
| Content type | `application/json` |
| Secret | el mismo valor que `WEBHOOK_SECRET` |
| Events | «Let me select individual events» → **Releases** |

!!! tip "HTTPS para el webhook"
    Si prefieres no exponer el puerto 9000 directamente, configura un proxy inverso en FrankenPHP (o
    Caddy) que enrute `/hooks/` al receptor local en `localhost:9000`. Así el webhook llega por el mismo
    puerto 443 ya abierto y el tráfico queda cifrado con tu certificado TLS existente.
