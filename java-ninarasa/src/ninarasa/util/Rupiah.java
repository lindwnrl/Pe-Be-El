package ninarasa.util;

import java.math.BigDecimal;
import java.text.DecimalFormat;
import java.text.DecimalFormatSymbols;
import java.util.Locale;

/** Format rupiah tanpa desimal, sama seperti tampilan aplikasi web. */
public final class Rupiah {

    private static final DecimalFormat FORMAT;

    static {
        DecimalFormatSymbols simbol = new DecimalFormatSymbols(Locale.US);
        simbol.setGroupingSeparator('.');
        FORMAT = new DecimalFormat("#,##0", simbol);
    }

    private Rupiah() {
    }

    public static String format(BigDecimal nilai) {
        if (nilai == null) {
            return "Rp 0";
        }
        return "Rp " + FORMAT.format(nilai);
    }

    public static BigDecimal dari(long nilai) {
        return BigDecimal.valueOf(nilai);
    }
}
