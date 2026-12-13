<%@ page session="true" contentType="text/html; charset=ISO-8859-1" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" jdbcDriver="com.mysql.jdbc.Driver" jdbcUrl="jdbc:mysql://localhost:3306/zakat_dw?useSSL=false" catalogUri="/WEB-INF/queries/zakat_dw.mondrian.xml"
   jdbcUser="root" jdbcPassword="" connectionPooling="false">
select {[Measures].[Beras (kg)], [Measures].[Jumlah Transaksi]} on columns, NON EMPTY {[Waktu].[Semua Waktu], [Waktu].[Tahun].Members, [Waktu].[2026].Children, [Waktu].[2026].[Q1].Children} on rows from [Penyaluran] where ([Jenis Zakat].[Zakat fitrah])
</jp:mondrianQuery>
<c:set var="title01" scope="session">Drill Down: Tahun 2026 ke Kuartal dan Bulan</c:set>
