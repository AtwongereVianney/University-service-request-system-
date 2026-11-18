import { defineConfig } from 'vite';
import { spawn } from 'node:child_process';
import { createConnection } from 'node:net';

function isPortOpen(port) {
  return new Promise(function (resolve) {
    const socket = createConnection({ host: '127.0.0.1', port: port });
    socket.setTimeout(500);
    socket.once('connect', function () {
      socket.destroy();
      resolve(true);
    });
    socket.once('error', function () {
      resolve(false);
    });
    socket.once('timeout', function () {
      socket.destroy();
      resolve(false);
    });
  });
}

async function waitForPort(port, phpProcess) {
  const deadline = Date.now() + 10000;

  while (Date.now() < deadline) {
    if (phpProcess.startupError) {
      throw phpProcess.startupError;
    }

    if (phpProcess.exitCode !== null) {
      throw new Error('PHP exited before the API server became ready.');
    }

    if (await isPortOpen(port)) {
      return;
    }

    await new Promise(function (resolve) {
      setTimeout(resolve, 100);
    });
  }

  throw new Error('PHP API server did not start listening within 10 seconds.');
}

function phpApiServer() {
  let phpProcess;

  return {
    name: 'usrs-php-api-server',
    async configureServer(server) {
      const port = 8000;

      if (await isPortOpen(port)) {
        server.config.logger.info('Using the PHP API server already listening on port ' + port + '.');
        return;
      }

      server.config.logger.info('Starting PHP API server on 127.0.0.1:' + port + '.');
      phpProcess = spawn('php', ['-S', '127.0.0.1:' + port], {
        cwd: process.cwd(),
        stdio: 'inherit',
        windowsHide: true,
      });
      phpProcess.startupError = null;
      phpProcess.on('error', function (error) {
        phpProcess.startupError = error;
      });
      server.httpServer.once('close', function () {
        if (phpProcess && phpProcess.exitCode === null) {
          phpProcess.kill();
        }
      });

      try {
        await waitForPort(port, phpProcess);
      } catch (error) {
        if (phpProcess.exitCode === null) {
          phpProcess.kill();
        }
        throw new Error('Could not start the PHP API server. Make sure PHP is installed and available on PATH. ' + error.message);
      }
    },
  };
}

// Relative base so the built site works from a GitHub Pages project URL
// (https://<user>.github.io/<repo>/) as well as from Netlify or Vercel.
export default defineConfig({
  plugins: [phpApiServer()],
  base: './',
  build: {
    rollupOptions: {
      input: {
        home: 'index.html',
        about: 'pages/about.html',
        services: 'pages/services.html',
        updates: 'pages/updates.html',
        request: 'pages/request.html',
        contact: 'pages/contact.html',
        admin: 'admin/index.html',
      },
    },
    outDir: 'dist',
  },
  server: {
    port: 5173,
    open: true,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
      },
    },
  },
});
