import java.io.InputStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.text.MessageFormat;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.Properties;
import javax.xml.parsers.DocumentBuilderFactory;
import org.w3c.dom.Element;
import org.w3c.dom.Node;
import org.xml.sax.InputSource;
import java.io.StringReader;

/** Offline contract test using Java Properties and MessageFormat, as used by Keycloak.
 * Argument order verified against Keycloak 26.8.2 themes/src/main/resources/theme/base/email/
 * html/executeActions.ftl and text/executeActions.ftl at https://github.com/keycloak/keycloak.
 */
public class KeycloakEmailMessagesCheck {
    public static void main(String[] args) throws Exception {
        Path root = Path.of(args[0]);
        for (String language : List.of("de", "en")) {
            Path file = root.resolve("deploy/keycloak/themes/clubunio/email/messages/messages_" + language + ".properties");
            for (byte value : Files.readAllBytes(file)) {
                check(value >= 0, "Catalog must be ASCII with Java Unicode escapes: " + language);
            }
            Properties messages = new Properties();
            try (InputStream stream = Files.newInputStream(file)) {
                messages.load(stream);
            }
            check(messages.getProperty("clubunioEmailAttribution").equals("Powered by ClubUnio"), "Brand attribution changed");
            String textPattern = messages.getProperty("executeActionsBody");
            String htmlPattern = messages.getProperty("executeActionsBodyHtml");
            for (String pattern : List.of(textPattern, htmlPattern)) {
                check(!pattern.replace("''", "").contains("'"), "MessageFormat apostrophes must be doubled");
                check(!pattern.contains("\\u") && !pattern.contains("\\n"), "Undecoded properties escape");
                for (int index : List.of(0, 2, 3, 4)) {
                    check(pattern.contains("{" + index + "}"), "Missing supported placeholder " + index);
                }
            }
            if (language.equals("de")) {
                check(textPattern.contains("F\u00fcr") && textPattern.contains("\u00d6ffne")
                    && textPattern.contains("best\u00e4tigst") && textPattern.contains("g\u00fcltig"), "German Unicode decoding failed");
            }
            String link = "https://auth.example.invalid/action?key=synthetic&client_id=club";
            // Both setup actions and unrelated action-email requests must remain truthful.
            for (String actions : List.of("Verify Email, Update Password, Configure OTP", "Update Profile, Terms and Conditions")) {
                for (String expiry : List.of("30 minutes", "7 days")) {
                    Object[] values = {link, 10080, "ClubUnio Realm", actions, expiry};
                    String text = new MessageFormat(textPattern, Locale.forLanguageTag(language)).format(values);
                    Object[] htmlValues = {link.replace("&", "&amp;"), 10080, "ClubUnio Realm", actions, expiry};
                    String html = new MessageFormat(htmlPattern, Locale.forLanguageTag(language)).format(htmlValues);
                    for (String value : List.of(link, "ClubUnio Realm", actions, expiry)) {
                        check(text.contains(value), "Plaintext dropped a supported argument");
                    }
                    check(!text.matches("(?s).*\\{[0-9]+\\}.*") && !html.matches("(?s).*\\{[0-9]+\\}.*"), "Unresolved placeholder");
                    check(text.contains("\n\n") && !text.contains("<p>"), "Plaintext paragraph encoding failed");
                    var factory = DocumentBuilderFactory.newInstance();
                    factory.setFeature("http://apache.org/xml/features/disallow-doctype-decl", true);
                    Element document = factory.newDocumentBuilder().parse(new InputSource(new StringReader("<body>" + html + "</body>"))).getDocumentElement();
                    var anchors = document.getElementsByTagName("a");
                    check(anchors.getLength() == 1 && ((Element) anchors.item(0)).getAttribute("href").equals(link), "Unexpected or altered action link");
                    List<String> paragraphs = new ArrayList<>();
                    for (Node node = document.getFirstChild(); node != null; node = node.getNextSibling()) {
                        check(node instanceof Element && node.getNodeName().equals("p"), "Unexpected email markup");
                        Element paragraph = (Element) node;
                        paragraphs.add(paragraph.getElementsByTagName("a").getLength() == 1 ? link : paragraph.getTextContent());
                    }
                    check(String.join("\n\n", paragraphs).equals(text), "HTML and plaintext instructions differ");
                }
            }
            System.out.println(language + ": Properties decoding, MessageFormat arguments and HTML/plaintext parity OK");
        }
    }

    private static void check(boolean condition, String message) {
        if (!condition) throw new AssertionError(message);
    }
}
