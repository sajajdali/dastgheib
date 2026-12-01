import { fileURLToPath, URL } from 'node:url'
import { readFileSync, writeFileSync, readdirSync, statSync, existsSync } from 'node:fs'
import { join, extname, resolve } from 'node:path'

import { defineConfig } from 'vite'
import { loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'

// نسخهٔ برنامه از package.json خوانده می‌شود (با «npm run release» بالا می‌رود) و همراه زمان build
// داخل برنامه، فایل version.json و آدرس فایل‌های ثابت public قرار می‌گیرد تا کش مرورگر پاک شود.
const appPackage = JSON.parse(readFileSync(new URL('./package.json', import.meta.url), 'utf8'))
const APP_VERSION = String(appPackage.version || '0.0.0')
const APP_BUILD_TIME = new Date().toISOString()
const versionPayload = () => JSON.stringify({ version: APP_VERSION, buildTime: APP_BUILD_TIME }, null, 2)

// فایل‌های HTML ثابت (گزارش‌ها و صفحهٔ سرنخ‌ها در iframe) کد یکتا نمی‌گیرند؛
// به آدرس‌های محلی js/css آن‌ها ?v=نسخه اضافه می‌شود.
const versionStaticHtml = (html, version) => html.replace(
  /(\s(?:src|href)=["'])((?!https?:|\/\/|data:|mailto:|#)[^"'?#]+\.(?:js|css))(["'])/gi,
  (_, start, path, end) => `${start}${path}?v=${encodeURIComponent(version)}${end}`,
)

const htmlFilesIn = (dir) => readdirSync(dir).flatMap((name) => {
  const path = join(dir, name)
  if (statSync(path).isDirectory()) return name === 'assets' ? [] : htmlFilesIn(path)
  return extname(name).toLowerCase() === '.html' && path !== join(dir, 'index.html') ? [path] : []
})

const appVersionPlugin = () => {
  let outDir = ''
  return {
    name: 'app-version',
    configResolved(config) {
      outDir = resolve(config.root, config.build.outDir)
    },
    configureServer(server) {
      server.middlewares.use('/version.json', (req, res) => {
        res.setHeader('Content-Type', 'application/json; charset=utf-8')
        res.setHeader('Cache-Control', 'no-store')
        res.end(versionPayload())
      })
    },
    generateBundle() {
      this.emitFile({ type: 'asset', fileName: 'version.json', source: versionPayload() })
    },
    closeBundle() {
      const root = outDir
      if (!existsSync(root)) return
      htmlFilesIn(root).forEach((file) => {
        const html = readFileSync(file, 'utf8')
        const next = versionStaticHtml(html, APP_VERSION)
        if (next !== html) writeFileSync(file, next)
      })
    },
  }
}

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const productionApiOrigin = (env.VITE_API_ORIGIN || 'https://api.s8n.ir').replace(/\/$/, '')
  const devApiTarget = (env.VITE_API_TARGET || 'http://127.0.0.1:8000').replace(/\/$/, '')
  // Fallback only for bare localhost / 127.0.0.1. Subdomain hosts like
  // demo.localhost and clinic1.localhost must be forwarded as-is so tenancy
  // resolves to the matching tenant DB instead of always hitting clinic1.
  const devTenantHostFallback = (env.VITE_TENANT_HOST || 'clinic1.localhost').trim()

  const resolveDevTenantHost = (req) => {
    const raw = String(req.headers.host || '').split(',')[0].trim()
    const hostname = raw.split(':')[0].toLowerCase()
    if (!hostname || hostname === 'localhost' || hostname === '127.0.0.1' || hostname === '[::1]' || hostname === '::1') {
      return devTenantHostFallback
    }
    return hostname
  }

  const withTenantHostProxy = (extra = {}) => ({
    target: devApiTarget,
    changeOrigin: false,
    configure: (proxy) => {
      proxy.on('proxyReq', (proxyReq, req) => {
        proxyReq.setHeader('host', resolveDevTenantHost(req))
      })
    },
    ...extra,
  })

  return {
  define: {
    __APP_VERSION__: JSON.stringify(APP_VERSION),
    __APP_BUILD_TIME__: JSON.stringify(APP_BUILD_TIME),
  },
  plugins: [
    vue(),
    appVersionPlugin(),
    // Keep DevTools available in the browser extension, but hide the floating
    // inspector / anchor badge that sits on top of the local Vite UI.
    vueDevTools({
      componentInspector: false,
    }),
    mode === 'production' && {
      name: 'production-same-origin-api',
      enforce: 'pre',
      transform(code, id) {
        if (!id.includes('/src/') && !id.includes('\\src\\')) return null
        return code.includes('http://127.0.0.1:8000')
          ? code.replaceAll('http://127.0.0.1:8000', productionApiOrigin)
          : null
      },
    },
  ].filter(Boolean),
  server: {
    host: true,
    proxy: {
      '/api': withTenantHostProxy(),
      '/external-api': withTenantHostProxy(),
      '/central-api': {
        target: devApiTarget,
        // Central routes are registered only on the central domain. Preserve
        // that host when the SPA proxies requests to the local Laravel port.
        changeOrigin: false,
        headers: { host: 'localhost' },
      },
      '/storage': {
        target: devApiTarget,
        changeOrigin: true,
      },
      '/tenant-files': withTenantHostProxy(),
      '/csrf-cookie': withTenantHostProxy(),
      '/login': withTenantHostProxy(),
      '/quick-login': withTenantHostProxy(),
      '/logout': withTenantHostProxy(),
      '/broadcasting/auth': withTenantHostProxy(),
    },
  },
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url))
    },
  },
  }
})
