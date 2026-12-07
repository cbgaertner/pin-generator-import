# Pin Generator Import

Erstellt aus der CSV-Datei mit den Texten, Links und Bildzuweisungen, die Import-Datei für Pin Generator. 
Alle fertig in eine Import-Datei exportierten Pins werden in der CSV-Datei entsprechend vermerkt, damit sie nicht nochmal exportiert werden.

## Verwendung

## LibreOffice Calc einrichten

### Makro zum temporären Anzeigen der Bilder in der Bilder-Tabelle erstellen

Unter __Extras > Makros > Makros verwalten > Basic__ auf den Button __Verwalten__ klicken.
Hier den Ordner __Standard__ in __Meine Makros__ anklicken und auf den Button __Neu__ klicken. Als Name "BildVorschau" eingeben und mit __OK__ bestätigen.
Das Popup schließen, in der linken Spalte das neue Modul "BildVorschau" auswählen und rechts auf den Button __Bearbeiten__ klicken.
Im Editorfenster den Beispieltext markieren und löschen. Stattdessen den folgenden Code einfügen:

```
Sub BilderTemporaerAnzeigen
    Dim oDoc As Object, oSheet As Object, oDrawPage As Object
    Dim oProvider As Object, oGraph As Object, oShape As Object
    Dim oCursor As Object, oCellURL As Object, oCellZiel As Object
    Dim sURL As String
    Dim i As Long, lastRow As Long
    Dim aProps(0) As New com.sun.star.beans.PropertyValue
    Dim aSize As New com.sun.star.awt.Size

    oDoc = ThisComponent
    oSheet = oDoc.Sheets(0)
    oDrawPage = oSheet.DrawPage
    oProvider = createUnoService("com.sun.star.graphic.GraphicProvider")

    ' --- HIER SPALTEN & GROESSE ANPASSEN ---
    Dim spalteURL As Integer : spalteURL = 0     ' 0 = Spalte A, 1 = Spalte B, 2 = Spalte C ...
    Dim spalteBild As Integer : spalteBild = 1   ' Zielspalte fuer das Bild (1 = Spalte B)
    Dim startZeile As Integer : startZeile = 1   ' 1 = Zeile 2 (Zeile 1 ist Ueberschrift)
    
    aSize.Width = 2500   ' Bildbreite in 1/100 mm (2500 = 2,5 cm)
    aSize.Height = 2500  ' Bildhoehe in 1/100 mm (2500 = 2,5 cm)
    ' ---------------------------------------

    ' Letzte ausgefuellte Zeile automatisch ermitteln
    oCursor = oSheet.createCursor()
    oCursor.gotoEndOfUsedArea(False)
    lastRow = oCursor.RangeAddress.EndRow

    For i = startZeile To lastRow
        oCellURL = oSheet.getCellByPosition(spalteURL, i)
        sURL = Trim(oCellURL.String)
        
        If Left(LCase(sURL), 4) = "http" Then
            oCellZiel = oSheet.getCellByPosition(spalteBild, i)
            oSheet.Rows(i).Height = aSize.Height + 200
            
            aProps(0).Name = "URL"
            aProps(0).Value = sURL
            
            On Error Resume Next
            oGraph = oProvider.queryGraphic(aProps())
            On Error GoTo 0
            
            If Not IsNull(oGraph) Then
                oShape = oDoc.createInstance("com.sun.star.drawing.GraphicObjectShape")
                oShape.Graphic = oGraph
                oDrawPage.add(oShape)
                oShape.Position = oCellZiel.Position
                oShape.Size = aSize
                oGraph = Nothing
            End If
        End If
    Next i

    MsgBox "Fertig! Die Bilder werden nun temporaer angezeigt."
End Sub
```

In der Icon-Leiste auf das __Speichern__-Icon klicken und das Fenster schließen.

### Button für das Makro erstellen

Unter __Extras > Anpassen__ links auf __Symbolleisten__ klicken. Unter __Kategorie__ ganz unten __Makros__ auswählen.
Unter __Meine Makros > Standard > BildVorschau__ das Makro __BilderTemporaerAnzeigen__ auswählen und in der Mitte den Pfeil
nach rechts auswählen. Den Befehl rechts ganz nach unten verschieben und mit dem Button __Einfügen > Trennlinie einfügen__ eine 
Trennlinie genau darüber einfügen. Speichern mit __OK__.

Mit der rechten Maustaste auf den Eintrag __BilderTemporaerAnzeigen__ klicken und __Symbol ändern__ auswählen. Mit dem
Button __Import__ die Date __assets/Icon Bild.png__ importieren und dann das neue Icon unter __Symbole__ auswählen. 
Mit __OK__ bestätigen.

### Makro verwenden

Die Datei __bilder.csv__ öffnen und auf den Button für das Makro in der Symbolleiste klicken. Warten bis die Bilder geladen sind
und das Popup-Fenster bestätigen. Die Bilder werden nur angezeigt, nicht aber abgespeichert, wenn Änderungen an der Datei
gespeichert werden.
