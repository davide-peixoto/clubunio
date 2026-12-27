package org.clubunio.keycloak;

import java.util.Properties;
import org.keycloak.email.EmailException;

public final class KeycloakInvitationRouteCheck {
    public static void main(String[] args) throws Exception {
        Properties p = new Properties();
        String callback = "https://my.club.test/vereinslogin/oidc/callback";
        String sender = "mail@club.test";
        p.setProperty("callback", callback);
        p.setProperty("from", sender);
        p.setProperty("brand", "club");
        p.setProperty("auth", "true");
        p.setProperty("starttls", "true");
        p.setProperty("password", "synthetic");
        var route = ClubUnioEmailProviderFactory.match(p, callback, sender);
        if (!sender.equals(route.get("from")) || route.containsKey("callback")) throw new AssertionError();
        route.clear();
        if (ClubUnioEmailProviderFactory.match(p, callback + "?other", sender) != null
                || ClubUnioEmailProviderFactory.match(p, callback, "mail@other.test") != null
                || ClubUnioEmailProviderFactory.readRoute("../other", callback, sender) != null
                || ClubUnioEmailProviderFactory.match(p, null, sender) != null) throw new AssertionError();
        p.remove("starttls");
        try {
            ClubUnioEmailProviderFactory.match(p, callback, sender);
            throw new AssertionError();
        } catch (EmailException expected) {
            System.out.println("Invitation transport checks passed");
        }
    }
}
