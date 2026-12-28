package com.stajtakipsistemi.okul;

import java.net.URI;
import java.net.URISyntaxException;

final class SchoolOrigin {
    static final String HOST = "stajtakipsistemi.com";
    static final String ENTRY = "https://" + HOST + "/";

    static boolean allows(String url) {
        if (url == null || url.indexOf('\\') >= 0) return false;
        try {
            URI uri = new URI(url);
            String authority = uri.getRawAuthority();
            return "https".equalsIgnoreCase(uri.getScheme())
                    && (HOST.equalsIgnoreCase(authority) || (HOST + ":443").equalsIgnoreCase(authority));
        } catch (URISyntaxException invalid) {
            return false;
        }
    }

    private SchoolOrigin() {}
}
