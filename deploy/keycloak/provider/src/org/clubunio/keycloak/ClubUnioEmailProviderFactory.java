package org.clubunio.keycloak;

import java.io.IOException;
import java.io.Reader;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.HashMap;
import java.util.Map;
import java.util.Properties;
import org.keycloak.email.EmailException;
import org.keycloak.email.EmailTemplateProvider;
import org.keycloak.email.freemarker.FreeMarkerEmailTemplateProvider;
import org.keycloak.email.freemarker.FreeMarkerEmailTemplateProviderFactory;
import org.keycloak.models.KeycloakSession;

public final class ClubUnioEmailProviderFactory extends FreeMarkerEmailTemplateProviderFactory {
    @Override
    public String getId() {
        return "clubunio";
    }

    @Override
    public EmailTemplateProvider create(KeycloakSession session) {
        return new FreeMarkerEmailTemplateProvider(session) {
            private String brand;
            private Map<String,String> transport;

            @Override
            public void sendExecuteActions(String link, long minutes) throws EmailException {
                try {
                    if ("clubunio".equals(realm.getName())) {
                        var query = session.getContext().getUri().getQueryParameters();
                        String client = query.getFirst("client_id");
                        String redirect = query.getFirst("redirect_uri");
                        String sender = query.getFirst("clubunio_sender");
                        if (sender != null) {
                            var route = readRoute(client, redirect, sender);
                            if (route != null) {
                                brand = route.remove("brand");
                                transport = route;
                            }
                        }
                    }
                    super.sendExecuteActions(link, minutes);
                } finally {
                    brand = null;
                    transport = null;
                }
            }

            @Override
            protected void send(Map<String,String> config, String subject, String text, String html,
                                String address) throws EmailException {
                super.send(transport == null ? config : transport, subject, text, html, address);
            }

            @Override
            protected void addLinkInfoIntoAttributes(String link, long expiration, Map<String, Object> attributes)
                    throws EmailException {
                super.addLinkInfoIntoAttributes(link, expiration, attributes);
                if (brand != null) {
                    attributes.put("clubunioMailBrand", brand);
                }
            }
        };
    }

    // Only the operator can provision transport credentials. No SMTP value comes from a request.
    static Map<String,String> readRoute(String client, String redirect, String sender) throws EmailException {
        if (client == null || !client.matches("[a-zA-Z0-9_-]{1,150}")) return null;
        Path file = Path.of("/etc/clubunio-keycloak-mail", client + ".properties");
        if (Files.notExists(file)) return null;
        Properties props = new Properties();
        try (Reader input = Files.newBufferedReader(file)) {
            props.load(input);
        } catch (IOException e) {
            throw new EmailException("Invitation transport unavailable");
        }
        return match(props, redirect, sender);
    }

    static Map<String,String> match(Properties props, String redirect, String sender) throws EmailException {
        if (redirect == null || !redirect.equals(props.getProperty("callback"))
                || sender == null || !sender.equals(props.getProperty("from"))) return null;
        if (!props.getProperty("brand", "").matches("[a-z0-9-]+")
                || !"true".equals(props.getProperty("auth"))
                || !("true".equals(props.getProperty("starttls")) || "true".equals(props.getProperty("ssl")))
                || props.getProperty("password", "").isBlank()) {
            throw new EmailException("Incomplete invitation transport");
        }
        Map<String,String> route = new HashMap<>();
        for (String key : props.stringPropertyNames()) route.put(key, props.getProperty(key));
        route.remove("callback");
        return route;
    }
}
