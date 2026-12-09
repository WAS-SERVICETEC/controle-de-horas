#!/usr/bin/perl
#********************************************************************************************************************************
# Programa: RH - Horas extras do Domínio -> Controle de Horas
# Autor: Willian
#
# 09/12/2026 - Criado - Willian - Lê no Domínio (bethadba) as horas extras pagas na folha da empresa 58 e envia para o
#              Controle de Horas (Plesk, api_folha.php), que mostra o painel por departamento e funcionário com o valor.
#
# Duas formas de rodar:
#   - Pelo navegador (cgi-bin, mesmo menu do RH): mostra o resumo por mês e o botão "Enviar para o Controle de Horas".
#   - Pela tarefa agendada (cron), sem tela:  perl form_otcbr_rh_horas_extras_dominio.pl --enviar
#     Sugestão: de hora em hora no horário comercial:  15 7-19 * * 1-6  cd /usr/lib/cgi-bin && perl form_otcbr_rh_horas_extras_dominio.pl --enviar
#
# Configuração (senha e chave) em /etc/apoio/horas_extras.conf - modelo em horas_extras.conf.exemplo. Nada de senha no SVN.
#********************************************************************************************************************************
use DBI;
use warnings;
use Encode qw(decode);
use JSON::PP;

my $CRON = (grep { $_ eq '--enviar' } @ARGV) ? 1 : 0;
my $CGI_ = !$CRON && $ENV{GATEWAY_INTERFACE};

#Versão e Nome do Programa
#--------------------------------------------------------------------------------------------------------------
$Programa = 'RHHEDOM';
$Arquivo = 'form_otcbr_rh_horas_extras_dominio.pl';
$Versao = 'v.20261209';
$TituloPrograma = "<b style='color:#0000FF'>RH</b> - Horas extras do Domínio";

if ($CGI_) {
	require CGI; CGI->import(qw/:all/);
	require CGI::Carp; CGI::Carp->import(qw(fatalsToBrowser));
	require "header.pl";
	require "top.pl";
	require "menu.pl";
	require "footer.pl";
	require "control.pl";
	print $header; print $top; print $menu;
	&pega_direitos($Programa);
	if ($Direitos[0] ne 'S') { &NaoAutorizado($Programa); exit; }
} else {
	eval { require "control.pl"; };   # pode trazer $dbhDominio; se não der, abre a conexão pelo .conf
}

# Configuração
#--------------------------------------------------------------------------------------------------------------
my %CFG = (empresa => 58, desde => '2025-01-01', coluna_horas => 'fm.VALOR_INF');
if (open(my $fc, '<', '/etc/apoio/horas_extras.conf')) {
	while (<$fc>) { s/\r?\n$//; next if /^\s*(#|$)/; my ($k, $v) = split(/=/, $_, 2); $CFG{trim($k)} = trim($v // ''); }
	close $fc;
}
$CFG{empresa} = 58;   # fixa: empresa 58
$CFG{coluna_horas} = 'fm.VALOR_INF' unless $CFG{coluna_horas} =~ /^fm\.[A-Z_]+$/i;
$CFG{desde} = '2025-01-01' unless $CFG{desde} =~ /^\d{4}-\d{2}-\d{2}$/;

sub trim { my $s = shift; $s =~ s/^\s+|\s+$//g; return $s; }
sub txt {   # Domínio devolve latin1: passa para texto (o JSON sai em UTF-8)
	my $s = shift; return '' unless defined $s; $s = trim($s);
	my $u = eval { decode('UTF-8', $s, Encode::FB_CROAK) };
	return defined $u ? $u : decode('cp1252', $s);
}
sub erro {
	my $m = shift;
	if ($CGI_) { print "<div class='content-wrapper'><section class='content'><div class='alert alert-danger'>$m</div></section></div>"; print $control; print $footer; }
	else { print STDERR "ERRO: $m\n"; }
	exit 1;
}

# Conexão com o Domínio
#--------------------------------------------------------------------------------------------------------------
my $dom = $dbhDominio;
if (!$dom) {
	erro('Falta dominio_dsn em /etc/apoio/horas_extras.conf (ou $dbhDominio no control.pl).') unless $CFG{dominio_dsn};
	$dom = DBI->connect($CFG{dominio_dsn}, $CFG{dominio_usuario}, $CFG{dominio_senha}, { RaiseError => 0, PrintError => 0, LongReadLen => 4000 })
		or erro('Não conectou no banco do Domínio: ' . ($DBI::errstr // ''));
}

# Horas extras pagas na folha: eventos cujo nome tem "EXTRA" ou "H.E." (50%, 100%, noturna, DSR s/ horas extras...)
#--------------------------------------------------------------------------------------------------------------
my $colH = $CFG{coluna_horas};
my $empInt = int($CFG{empresa});   # número fixo (58): vai direto no SQL, como inteiro
my $sql = "
	SELECT fm.CODI_EMP EMP, fm.I_EMPREGADOS COD_FUN, fu.cpf CPF, fu.nome NOMEFUN,
	       fu.I_CARGOS CODCARGO, c.NOME CARGO, fu.i_depto COD_DEPTO, d.NOME DEPTO,
	       fm.DATA DATAFOLHA, fm.TIPO_PROCES TIPO, fm.I_EVENTOS CODEVE, e.NOME EVENTO,
	       $colH HORAS, fm.VALOR_CAL VALOR, fm.PROV_DESC PD, fm.ORIGEM ORIGEM
	FROM bethadba.FOMOVTO fm
	JOIN bethadba.FOEMPREGADOS fu ON fu.CODI_EMP = fm.CODI_EMP AND fu.I_EMPREGADOS = fm.I_EMPREGADOS
	JOIN bethadba.FOCARGOS c ON c.CODI_EMP = fu.CODI_EMP AND c.I_CARGOS = fu.I_CARGOS
	JOIN bethadba.FOEVENTOS e ON e.CODI_EMP = fm.CODI_EMP AND e.I_EVENTOS = fm.I_EVENTOS
	JOIN bethadba.fodepto d ON d.CODI_EMP = fu.CODI_EMP AND d.I_DEPTO = fu.I_DEPTO
	WHERE fm.CODI_EMP = $empInt
	  AND fm.DATA >= ?
	  AND (UPPER(e.NOME) LIKE '%EXTRA%' OR UPPER(e.NOME) LIKE '%H.E.%' OR UPPER(e.NOME) LIKE 'H.E %' OR UPPER(e.NOME) LIKE 'HE %')
	ORDER BY fm.DATA, fu.nome";
my $sth = $dom->prepare($sql) or erro('Erro no SQL do Domínio: ' . $dom->errstr);
$sth->execute($CFG{desde}) or erro('Erro ao consultar o Domínio: ' . $sth->errstr . " (se a coluna $colH não existir, troque coluna_horas no .conf)");

my @linhas; my %porMes; my ($tH, $tV) = (0, 0);
while (my $r = $sth->fetchrow_hashref('NAME_uc')) {
	my $data = substr($r->{DATAFOLHA} // '', 0, 10);
	next unless $data =~ /^\d{4}-\d{2}-\d{2}$/;
	my $h = ($r->{HORAS} // 0) + 0; my $v = ($r->{VALOR} // 0) + 0;
	push @linhas, {
		cod_fun => $r->{COD_FUN} + 0, cpf => txt($r->{CPF}), nome => txt($r->{NOMEFUN}),
		cod_cargo => defined $r->{CODCARGO} ? $r->{CODCARGO} + 0 : undef, cargo => txt($r->{CARGO}),
		cod_depto => defined $r->{COD_DEPTO} ? $r->{COD_DEPTO} + 0 : undef, depto => txt($r->{DEPTO}),
		data => $data, tipo => defined $r->{TIPO} ? $r->{TIPO} + 0 : undef, cod_eve => $r->{CODEVE} + 0, evento => txt($r->{EVENTO}),
		horas => $h, valor => $v, pd => txt($r->{PD}), origem => txt($r->{ORIGEM}),
	};
	my $m = substr($data, 0, 7); $porMes{$m}{h} += $h; $porMes{$m}{v} += $v; $porMes{$m}{n}++;
	$tH += $h; $tV += $v;
}

# Envio para o Controle de Horas
#--------------------------------------------------------------------------------------------------------------
sub enviar {
	erro('Falta horas_url ou horas_chave em /etc/apoio/horas_extras.conf.') unless $CFG{horas_url} && $CFG{horas_chave};
	my $json = JSON::PP->new->utf8->canonical->encode({ empresa => $CFG{empresa} + 0, desde => $CFG{desde}, linhas => \@linhas });
	my ($st, $corpo);
	my $ok = eval {
		require HTTP::Tiny;
		my $ht = HTTP::Tiny->new(timeout => 120, verify_SSL => 1);
		die "sem SSL\n" unless $ht->can_ssl;
		my $res = $ht->post($CFG{horas_url}, { headers => { 'Content-Type' => 'application/json', 'X-Chave' => $CFG{horas_chave} }, content => $json });
		($st, $corpo) = ($res->{status}, $res->{content}); 1;
	};
	if (!$ok) {   # sem o módulo de SSL do Perl: usa o curl do servidor
		my $tmp = "/tmp/horas_extras_$$.json";
		open(my $fh, '>', $tmp) or erro("Não gravou $tmp"); binmode $fh; print $fh $json; close $fh;
		my $chave = $CFG{horas_chave}; $chave =~ s/[^A-Za-z0-9_\-]//g;
		my $url = $CFG{horas_url}; $url =~ s/[^A-Za-z0-9:\/._\-?=&]//g;
		$corpo = `curl -sS --max-time 120 -w '\\n%{http_code}' -H 'Content-Type: application/json' -H 'X-Chave: $chave' --data-binary \@$tmp '$url' 2>&1`;
		unlink $tmp;
		($corpo, $st) = $corpo =~ /^(.*)\n(\d{3})$/s ? ($1, $2) : ($corpo, 0);
	}
	my $r = eval { decode_json($corpo // '') } || {};
	return ($st == 200 && $r->{ok}) ? (1, "Enviado: $r->{linhas} lançamento(s) de hora extra.") : (0, "Falhou ($st): " . ($r->{erro} // $corpo // ''));
}

if ($CRON) {
	my ($ok, $msg) = enviar();
	print scalar(localtime) . " - " . scalar(@linhas) . " linhas lidas - $msg\n";
	exit($ok ? 0 : 1);
}

# Tela (navegador)
#--------------------------------------------------------------------------------------------------------------
my $aviso = '';
if (url_param('acao') && url_param('acao') eq 'ENVIAR') {
	my ($ok, $msg) = enviar();
	$aviso = "<div class='alert alert-" . ($ok ? 'success' : 'danger') . "'>$msg</div>";
}
sub br { my $n = sprintf('%.2f', shift); $n =~ s/\./,/; 1 while $n =~ s/^(\d+)(\d{3})/$1.$2/; return $n; }
my $tab = '';
for my $m (sort keys %porMes) {
	my ($a, $mm) = split /-/, $m;
	$tab .= "<tr><td>$mm/$a</td><td align='right'>$porMes{$m}{n}</td><td align='right'>" . br($porMes{$m}{h}) . "</td><td align='right'>R\$ " . br($porMes{$m}{v}) . "</td></tr>";
}
my $n = scalar @linhas;
print <<HTML;
	<div class="content-wrapper">
		<section class="content-header"><h1>$TituloPrograma <small> - $Programa - $Versao</small></h1></section>
		<section class="content">
			$aviso
			<div class="box box-solid box-primary">
				<div class="box-body">
					<p>Empresa <b>$CFG{empresa}</b> desde <b>$CFG{desde}</b> · eventos com "EXTRA" ou "H.E." no nome · horas em <b>$colH</b> · <b>$n</b> lançamento(s).</p>
					<table class="table table-bordered table-striped">
						<thead><tr style="background-color:#162A75; color:white;"><th>Competência</th><th style="text-align:right">Lançamentos</th><th style="text-align:right">Horas</th><th style="text-align:right">Valor</th></tr></thead>
						<tbody>$tab</tbody>
						<tfoot><tr style="background-color:#162A75; color:white;"><td>TOTAL GERAL</td><td align="right">$n</td><td align="right">@{[ br($tH) ]}</td><td align="right">R\$ @{[ br($tV) ]}</td></tr></tfoot>
					</table>
				</div>
				<div class="box-footer">
					<button type="button" class="btn btn-primary" onclick="window.location='?acao=ENVIAR';">
						<span class="glyphicon glyphicon-send"></span>&nbsp;&nbsp;Enviar para o Controle de Horas&nbsp;&nbsp;
					</button>
				</div>
			</div>
		</section>
	</div>
HTML
print $control;
print $footer;
