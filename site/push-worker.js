"use strict";

self.addEventListener("push", function (event) {
    let payload = {};
    if (event.data) {
        try {
            payload = event.data.json();
        } catch (error) {
            payload = { body: event.data.text() };
        }
    }

    const title = typeof payload.title === "string" && payload.title
        ? payload.title
        : "Lembrete do FlowUp";
    const options = {
        body: typeof payload.body === "string" ? payload.body : "Um alarme das suas notas chegou.",
        icon: new URL("assets/img/flowUp02.png", self.registration.scope).href,
        badge: new URL("assets/img/flowUp02.png", self.registration.scope).href,
        data: { url: typeof payload.url === "string" ? payload.url : "mural.php" }
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener("notificationclick", function (event) {
    event.notification.close();
    const target = new URL(event.notification.data.url, self.registration.scope);
    if (target.origin !== self.location.origin) return;

    event.waitUntil(clients.matchAll({ type: "window", includeUncontrolled: true }).then(function (windows) {
        for (const client of windows) {
            if (client.url.startsWith(self.registration.scope) && "focus" in client) {
                return client.navigate(target.href).then(function () { return client.focus(); });
            }
        }
        return clients.openWindow(target.href);
    }));
});
