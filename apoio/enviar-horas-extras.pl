#!/usr/bin/perl
#********************************************************************************************************************************
# Envia as horas extras pagas na folha do Domínio (empresa 58) para o Controle de Horas (api_folha.php).
# Mesmo modelo do enviar-producao.pl do Lensware: roda no servidor Apoio (que enxerga o banco do Domínio na rede interna),
# pelo cron, e só LÊ o banco.
#     15 7-19 * * 1-6 /usr/bin/perl /var/www/cgi-bin/enviar-horas-extras.pl >> /var/log/horas-extras.log 2>&1
#
# Manda, a cada rodada, tudo desde 'desde' (padrão 2025-01-01): o Controle de Horas substitui esse período (não duplica).
# Hora extra = evento do Domínio cujo nome tem "EXTRA" ou "H.E." (50%, 100%, noturna, DSR s/ horas extras...).
#
# Pode ficar no SVN (junto dos painéis): NÃO tem senha nem chave.
#   - arquivo só do servidor, fora do SVN (padrão /opt/crm/horas-extras.conf, chmod 600):
#         chave = A_MESMA_folha_chave_DO_config.php_DO_CONTROLE_DE_HORAS
#         url   = https://<subdominio-do-controle-de-horas>/api_folha.php
#     acesso ao Domínio, no mesmo arquivo:  dsn = dbi:ODBC:DSN=DOMINIO · usuario = ... · senha = ...
#     ou, se não vier no .conf, do /var/www/cgi-bin/db_acessos.cfg ($bancoDominio, $usuarioDominio, $passwordDominio)
#     opcionais: desde = 2025-01-01 · coluna_horas = fm.VALOR_INF (coluna da FOMOVTO com a QUANTIDADE de horas)
# Outro caminho para o arquivo: --config /caminho/horas-extras.conf
# Para testar sem enviar: perl enviar-horas-extras.pl --teste   (mostra o total por mês)
# Aberto pelo navegador (cgi-bin), recusa: só roda pelo terminal ou pelo cron.
#********************************************************************************************************************************
use strict;
use warnings;
use utf8;
use DBI;
use JSON::PP;
use Encode qw(decode);
use POSIX qw(strftime);

# no cgi-bin, alguém poderia abrir pelo navegador e disparar o envio: recusa
if ($ENV{GATEWAY_INTERFACE} || $ENV{REQUEST_METHOD}) {
	print "Status: 403 Forbidden\nContent-Type: text/plain; charset=utf-8\n\nEste script roda só pelo cron do servidor.\n";
	exit 0;
}

# ===== CONFIGURAÇÃO =============================================================================================================
my %CFG = (
	empresa      => 58,                 # fixa
	desde        => '2025-01-01',
	coluna_horas => 'fm.VALOR_INF',
);
# ===============================================================================================================================

binmode STDOUT, ':encoding(UTF-8)'; binmode STDERR, ':encoding(UTF-8)';
my $teste = grep { $_ eq '--teste' } @ARGV;
my $agora = strftime('%d/%m/%Y %H:%M:%S', localtime);

my $arqConf = '/opt/crm/horas-extras.conf';
for my $i (0 .. $#ARGV) { $arqConf = $ARGV[$i + 1] if $ARGV[$i] eq '--config' && defined $ARGV[$i + 1]; }
open(my $fc, '<', $arqConf) or die "$agora Não achei o arquivo de configuração $arqConf (veja o topo deste script).\n";
while (my $l = <$fc>) {
	next if $l =~ /^\s*(#|$)/;
	$CFG{lc $1} = $2 if $l =~ /^\s*(\w+)\s*=\s*(.*?)\s*$/;
}
close $fc;
$CFG{empresa} = 58;
$CFG{desde} = '2025-01-01' unless $CFG{desde} =~ /^\d{4}-\d{2}-\d{2}$/;
$CFG{coluna_horas} = 'fm.VALOR_INF' unless $CFG{coluna_horas} =~ /^fm\.[A-Za-z_]+$/;

# acesso ao Domínio: do .conf ou, se não veio, do db_acessos.cfg dos painéis
my $acessos = $CFG{acessos} || '/var/www/cgi-bin/db_acessos.cfg';
if (!(defined $CFG{dsn} && length $CFG{dsn}) && -r $acessos) {
	{ package main; no strict; no warnings; do $acessos; }
	die "$agora Não consegui ler $acessos: " . ($@ || $!) . "\n" if $@;
	no strict 'vars'; no warnings 'once';
	$CFG{dsn}     = $main::bancoDominio    if defined $main::bancoDominio;
	$CFG{usuario} = $main::usuarioDominio  if defined $main::usuarioDominio;
	$CFG{senha}   = $main::passwordDominio if defined $main::passwordDominio;
	print "$agora acesso ao Domínio lido de $acessos\n" if $teste && $CFG{dsn};
}
die "$agora Falta 'dsn' do Domínio (em $arqConf ou \$bancoDominio no $acessos).\n" unless defined $CFG{dsn} && length $CFG{dsn};
# $bancoDominio pode ser o DSN inteiro ("DBI:ODBC:Contabil") ou só o nome da conexão ODBC ("Contabil")
$CFG{dsn} = "dbi:ODBC:$CFG{dsn}" unless $CFG{dsn} =~ /^dbi:/i;
unless ($teste) { for my $k (qw(chave url)) { die "$agora Falta '$k' em $arqConf.\n" unless defined $CFG{$k} && length $CFG{$k}; } }

my $dom = DBI->connect($CFG{dsn}, $CFG{usuario} // '', $CFG{senha} // '', { RaiseError => 1, PrintError => 0, LongReadLen => 4000 })
	or die "$agora Não conectei no banco do Domínio: $DBI::errstr\n";

sub txt {   # o Domínio devolve latin1: passa para texto (o JSON sai em UTF-8)
	my $s = shift; return '' unless defined $s; $s =~ s/^\s+|\s+$//g;
	my $u = eval { decode('UTF-8', $s, Encode::FB_CROAK) };
	return defined $u ? $u : decode('cp1252', $s);
}

my $emp = int($CFG{empresa});
my $colH = $CFG{coluna_horas};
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
	WHERE fm.CODI_EMP = $emp
	  AND fm.DATA >= ?
	  AND (UPPER(e.NOME) LIKE '%EXTRA%' OR UPPER(e.NOME) LIKE '%H.E.%' OR UPPER(e.NOME) LIKE 'H.E %' OR UPPER(e.NOME) LIKE 'HE %')
	ORDER BY fm.DATA, fu.nome";
my $sth = eval { my $s = $dom->prepare($sql); $s->execute($CFG{desde}); $s }
	or die "$agora Erro ao consultar o Domínio: " . ($@ || '') . "(se a coluna $colH não existir, troque coluna_horas no .conf)\n";

my (@linhas, %porMes);
while (my $r = $sth->fetchrow_hashref('NAME_uc')) {
	my $data = substr($r->{DATAFOLHA} // '', 0, 10);
	next unless $data =~ /^\d{4}-\d{2}-\d{2}$/;
	my ($h, $v) = (($r->{HORAS} // 0) + 0, ($r->{VALOR} // 0) + 0);
	# horas só nos eventos de percentual (50%, 100%...): reflexo no DSR e "mês anterior" são só valor
	# (no 241 "HORAS EXTRAS Mês Anterior" a VALOR_INF traz o próprio valor em R$, não horas)
	$h = 0 if ($r->{EVENTO} // '') =~ /DSR|REFLEXO/i || ($r->{EVENTO} // '') !~ /\d\s*%/;
	push @linhas, {
		cod_fun => $r->{COD_FUN} + 0, cpf => txt($r->{CPF}), nome => txt($r->{NOMEFUN}),
		cod_cargo => defined $r->{CODCARGO} ? $r->{CODCARGO} + 0 : undef, cargo => txt($r->{CARGO}),
		cod_depto => defined $r->{COD_DEPTO} ? $r->{COD_DEPTO} + 0 : undef, depto => txt($r->{DEPTO}),
		data => $data, tipo => defined $r->{TIPO} ? $r->{TIPO} + 0 : undef, cod_eve => $r->{CODEVE} + 0, evento => txt($r->{EVENTO}),
		horas => $h, valor => $v, pd => txt($r->{PD}), origem => txt($r->{ORIGEM}),
	};
	my $m = substr($data, 0, 7); $porMes{$m}{h} += $h; $porMes{$m}{v} += $v; $porMes{$m}{n}++;
}
$sth->finish;
$dom->disconnect;

if ($teste) {
	printf "%s empresa %d desde %s · horas em %s · %d lançamento(s) de hora extra\n", $agora, $emp, $CFG{desde}, $colH, scalar @linhas;
	printf "  %s  %5d lanç.  %10.2f h  R\$ %12.2f\n", $_, $porMes{$_}{n}, $porMes{$_}{h}, $porMes{$_}{v} for sort keys %porMes;
	my %ev; for (@linhas) { my $k = $_->{cod_eve} . ' ' . $_->{evento}; $ev{$k}{n}++; $ev{$k}{h} += $_->{horas}; $ev{$k}{v} += $_->{valor}; }
	print "  por evento:\n";
	printf "    %-34s %5d lanç.  %10.2f h  R\$ %12.2f\n", $_, $ev{$_}{n}, $ev{$_}{h}, $ev{$_}{v} for sort keys %ev;
	print "  (teste: nada foi enviado)\n";
	exit 0;
}

# envio: HTTP::Tiny com SSL; sem o módulo de SSL do Perl, usa o curl do servidor
my $json = JSON::PP->new->utf8->canonical->encode({ empresa => $emp, desde => $CFG{desde}, linhas => \@linhas });
my ($st, $corpo) = (0, '');
my $ok = eval {
	require HTTP::Tiny;
	my $ht = HTTP::Tiny->new(timeout => 120, verify_SSL => 1);
	die "sem SSL\n" unless $ht->can_ssl;
	my $res = $ht->post($CFG{url}, { headers => { 'Content-Type' => 'application/json', 'X-Chave' => $CFG{chave} }, content => $json });
	($st, $corpo) = ($res->{status}, $res->{content}); 1;
};
if (!$ok) {
	my $tmp = "/tmp/horas_extras_$$.json";
	open(my $fh, '>', $tmp) or die "$agora Não gravei $tmp\n"; binmode $fh; print $fh $json; close $fh;
	(my $chave = $CFG{chave}) =~ s/[^A-Za-z0-9_\-]//g;
	(my $url = $CFG{url}) =~ s/[^A-Za-z0-9:\/._\-?=&]//g;
	$corpo = `curl -sS --max-time 120 -w '\\n%{http_code}' -H 'Content-Type: application/json' -H 'X-Chave: $chave' --data-binary \@$tmp '$url' 2>&1`;
	unlink $tmp;
	($corpo, $st) = $corpo =~ /^(.*)\n(\d{3})$/s ? ($1, $2) : ($corpo, 0);
}
my $r = eval { decode_json($corpo // '') } || {};
if ($st == 200 && $r->{ok}) { print "$agora enviado: $r->{linhas} lançamento(s) de hora extra (empresa $emp desde $CFG{desde})\n"; exit 0; }
print "$agora FALHOU ($st): " . ($r->{erro} // $corpo // '') . "\n";
exit 1;
