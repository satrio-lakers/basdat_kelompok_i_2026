<%@ page session="true" contentType="text/html; charset=ISO-8859-1" %>
<%@ taglib uri="http://www.tonbeller.com/jpivot" prefix="jp" %>
<%@ taglib prefix="c" uri="http://java.sun.com/jstl/core" %>
<jp:mondrianQuery id="query01" jdbcDriver="com.mysql.jdbc.Driver" jdbcUrl="jdbc:mysql://localhost:3306/zakat_dw?useSSL=false" catalogUri="/WEB-INF/queries/zakat_dw.mondrian.xml"
   jdbcUser="root" jdbcPassword="" connectionPooling="false">
select {[Waktu].[2024], [Waktu].[2025], [Waktu].[2026], [Waktu].[Semua Waktu]} on columns, {[Lokasi Panti].[Indonesia], [Lokasi Panti].[Pulau].Members} on rows from [Penyaluran] where ([Measures].[Beras (kg)], [Jenis Zakat].[Zakat fitrah])
</jp:mondrianQuery>
<c:set var="title01" scope="session">Pivot: Pulau dan Tahun, Zakat Fitrah</c:set>
