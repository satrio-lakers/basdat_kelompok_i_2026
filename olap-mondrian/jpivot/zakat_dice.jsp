<%@ page session="true" contentType="text/html; charset=ISO-8859-1" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" jdbcDriver="com.mysql.jdbc.Driver" jdbcUrl="jdbc:mysql://localhost:3306/zakat_dw?useSSL=false" catalogUri="/WEB-INF/queries/zakat_dw.mondrian.xml"
   jdbcUser="root" jdbcPassword="" connectionPooling="false">
select Crossjoin({[Waktu].[2025], [Waktu].[2026]}, {[Measures].[Nilai Zakat (Rp)], [Measures].[Jumlah Transaksi]}) on columns, [Lokasi Panti].[Jawa].Children on rows from [Penyaluran] where ([Jenis Zakat].[Zakat maal], [Periode Ramadan].[Ramadan])
</jp:mondrianQuery>
<c:set var="title01" scope="session">Dice: Zakat Maal saat Ramadan di Pulau Jawa, 2025 dan 2026</c:set>
